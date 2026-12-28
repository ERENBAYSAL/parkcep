<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Mail\Notices;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\FeedbackMessage;
use App\Models\FeedbackTicket;
use App\Models\User;
use App\Services\MailNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Platform yoneticisinin geri bildirim gelen kutusu: gorur, durum/oncelik verir, yanitlar, ic not birakir. */
class FeedbackController extends Controller
{
    public function summary(): JsonResponse
    {
        $counts = $this->counts();

        return response()->json(['open' => $counts['open'], 'new' => $counts['new']]);
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', 'nullable', Rule::in(['open', ...FeedbackTicket::STATUSES])],
            'type' => ['sometimes', 'nullable', Rule::in(FeedbackTicket::TYPES)],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $query = FeedbackTicket::query()->with('user:id,name,role');

        $status = $data['status'] ?? null;

        if ($status === 'open') {
            $query->whereIn('status', ['new', 'in_progress']);
        } elseif ($status) {
            $query->where('status', $status);
        }

        if (! empty($data['type'])) {
            $query->where('type', $data['type']);
        }

        if (! empty($data['q'])) {
            $like = '%'.$data['q'].'%';

            $query->where(function ($inner) use ($like) {
                $inner->where('subject', 'like', $like)
                    ->orWhereIn('id', FeedbackMessage::query()->where('body', 'like', $like)->select('ticket_id'));
            });
        }

        $page = $query->orderByDesc('last_activity_at')->orderByDesc('id')->paginate($data['per_page'] ?? 25);

        $businesses = Business::withoutGlobalScopes()
            ->whereIn('id', $page->getCollection()->pluck('business_id')->filter()->unique())
            ->pluck('name', 'id');

        return response()->json([
            'data' => $page->getCollection()->map(fn (FeedbackTicket $ticket) => $this->present($ticket, $businesses))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
            'counts' => $this->counts(),
        ]);
    }

    public function show(int $ticket): JsonResponse
    {
        $model = FeedbackTicket::with('user:id,name,email,role')->findOrFail($ticket);

        $businesses = Business::withoutGlobalScopes()->whereKey($model->business_id)->pluck('name', 'id');

        $messages = FeedbackMessage::where('ticket_id', $model->id)->with('user:id,name,role')->orderBy('id')->get();

        return response()->json([
            'data' => $this->present($model, $businesses) + [
                'context' => $model->context,
                'resolved_at' => $model->resolved_at?->toIso8601String(),
                'submitter' => [
                    'id' => $model->user->id,
                    'name' => $model->user->name,
                    'email' => $model->user->email,
                    'title' => $model->user->role->label(),
                ],
            ],
            'messages' => $messages->map(fn (FeedbackMessage $message) => [
                'id' => $message->id,
                'body' => $message->body,
                'internal' => $message->is_internal,
                'from_platform' => $message->user?->role === UserRole::PlatformAdmin,
                'author' => $message->user?->name,
                'title' => $message->user?->role->label(),
                'created_at' => $message->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function update(Request $request, int $ticket): JsonResponse
    {
        $model = FeedbackTicket::findOrFail($ticket);

        $data = $request->validate([
            'status' => ['sometimes', Rule::in(FeedbackTicket::STATUSES)],
            'priority' => ['sometimes', Rule::in(FeedbackTicket::PRIORITIES)],
        ]);

        if ($data === []) {
            throw ValidationException::withMessages(['status' => ['Durum veya oncelik belirtin.']]);
        }

        $before = ['status' => $model->status, 'priority' => $model->priority];

        $fill = $data + ['last_activity_at' => now()];

        if (isset($data['status'])) {
            $fill['resolved_at'] = $data['status'] === 'resolved' ? now() : ($data['status'] === 'closed' ? $model->resolved_at : null);
        }

        $model->forceFill($fill)->save();

        AuditLog::record('feedback.updated', $model, ['before' => $before, 'after' => $data], $model->business_id, $request->user());

        return response()->json(['data' => ['id' => $model->id, 'status' => $model->status, 'priority' => $model->priority]]);
    }

    public function reply(Request $request, int $ticket): JsonResponse
    {
        $user = $request->user();
        $model = FeedbackTicket::findOrFail($ticket);

        $data = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:4000'],
            'internal' => ['sometimes', 'boolean'],
        ]);

        $internal = (bool) ($data['internal'] ?? false);

        DB::transaction(function () use ($model, $user, $data, $internal) {
            $message = new FeedbackMessage;
            $message->forceFill([
                'ticket_id' => $model->id,
                'user_id' => $user->id,
                'body' => trim($data['body']),
                'is_internal' => $internal,
            ])->save();

            $fill = ['last_activity_at' => now()];

            if (! $internal) {
                $fill['submitter_unread'] = true;

                if ($model->status === 'new') {
                    $fill['status'] = 'in_progress';
                }
            }

            $model->forceFill($fill)->save();

            AuditLog::record('feedback.replied', $model, ['internal' => $internal], $model->business_id, $user);
        });

        if (! $internal) {
            $submitter = User::find($model->user_id);

            if ($submitter !== null) {
                app(MailNotifier::class)->send($submitter, 'support', Notices::feedbackReply($submitter->name, $model->subject));
            }
        }

        return response()->json(['data' => ['id' => $model->id, 'status' => $model->fresh()->status]], 201);
    }

    /** @return array{new: int, in_progress: int, resolved: int, closed: int, total: int, open: int, high_priority_open: int} */
    private function counts(): array
    {
        $by = FeedbackTicket::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $counts = [];

        foreach (FeedbackTicket::STATUSES as $status) {
            $counts[$status] = (int) ($by[$status] ?? 0);
        }

        $counts['total'] = array_sum($counts);
        $counts['open'] = $counts['new'] + $counts['in_progress'];
        $counts['high_priority_open'] = FeedbackTicket::whereIn('status', ['new', 'in_progress'])->where('priority', 'high')->count();

        return $counts;
    }

    private function present(FeedbackTicket $ticket, $businesses): array
    {
        return [
            'id' => $ticket->id,
            'type' => $ticket->type,
            'subject' => $ticket->subject,
            'status' => $ticket->status,
            'priority' => $ticket->priority,
            'submitter_name' => $ticket->user?->name,
            'submitter_title' => $ticket->user?->role->label(),
            'business' => $ticket->business_id !== null
                ? ['id' => $ticket->business_id, 'name' => $businesses[$ticket->business_id] ?? null]
                : null,
            'created_at' => $ticket->created_at?->toIso8601String(),
            'last_activity_at' => $ticket->last_activity_at?->toIso8601String(),
        ];
    }
}
