<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\FeedbackMessage;
use App\Models\FeedbackTicket;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Geri bildirim: isletme yoneticisi, personel ve musteri platforma sorun/oneri/sikayet/soru iletir ve yanitlari gorur.
 * Herkes yalnizca KENDI kayitlarini gorur. Platform ekibinin ic notlari gonderene gosterilmez.
 */
class FeedbackController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $page = FeedbackTicket::where('user_id', $user->id)
            ->orderByDesc('last_activity_at')
            ->orderByDesc('id')
            ->paginate(20);

        return response()->json([
            'data' => $page->getCollection()->map(fn (FeedbackTicket $ticket) => $this->present($ticket))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'unread' => FeedbackTicket::where('user_id', $user->id)->where('submitter_unread', true)->count(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'type' => ['required', Rule::in(FeedbackTicket::TYPES)],
            'subject' => ['required', 'string', 'min:5', 'max:150'],
            'body' => ['required', 'string', 'min:10', 'max:4000'],
            'context' => ['nullable', 'string', 'max:255'],
        ]);

        $ticket = DB::transaction(function () use ($user, $data) {
            $ticket = new FeedbackTicket;
            $ticket->forceFill([
                'user_id' => $user->id,
                'business_id' => $user->business_id,
                'type' => $data['type'],
                'subject' => trim($data['subject']),
                'status' => 'new',
                'priority' => 'normal',
                'context' => $data['context'] ?? null,
                'submitter_unread' => false,
                'last_activity_at' => now(),
            ])->save();

            $this->addMessage($ticket, $user, $data['body'], false);

            AuditLog::record('feedback.created', $ticket, ['type' => $data['type']], $user->business_id, $user);

            return $ticket;
        });

        return response()->json(['data' => $this->present($ticket)], 201);
    }

    public function show(Request $request, int $ticket): JsonResponse
    {
        $user = $request->user();

        $model = FeedbackTicket::where('user_id', $user->id)->findOrFail($ticket);

        if ($model->submitter_unread) {
            $model->forceFill(['submitter_unread' => false])->save();
        }

        $messages = FeedbackMessage::where('ticket_id', $model->id)
            ->where('is_internal', false)
            ->with('user:id,name,role')
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => $this->present($model) + ['context' => $model->context],
            'messages' => $messages->map(fn (FeedbackMessage $message) => [
                'id' => $message->id,
                'body' => $message->body,
                'mine' => $message->user_id === $user->id,
                'author' => $message->user_id === $user->id
                    ? 'Siz'
                    : ($message->user?->role === UserRole::PlatformAdmin ? 'Destek ekibi' : $message->user?->name),
                'created_at' => $message->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function reply(Request $request, int $ticket): JsonResponse
    {
        $user = $request->user();

        $model = FeedbackTicket::where('user_id', $user->id)->findOrFail($ticket);

        $data = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:4000'],
            'reopen' => ['sometimes', 'boolean'],
        ]);

        if ($model->status === 'closed') {
            return response()->json([
                'message' => 'Kapanmis geri bildirime yanit yazilamaz; yeni bir geri bildirim olusturun.',
                'code' => 'feedback_closed',
            ], 409);
        }

        // Cozuldu olarak isaretlenmis konuya ancak bilincli "yeniden ac" ile yazilir; aksi halde konu kendiliginden acilmaz.
        if ($model->status === 'resolved' && ! ($data['reopen'] ?? false)) {
            return response()->json([
                'message' => 'Bu konu cozuldu olarak isaretlendi. Sorun devam ediyorsa "Yeniden ac" ile yazin.',
                'code' => 'feedback_resolved',
            ], 409);
        }

        DB::transaction(function () use ($model, $user, $data) {
            $this->addMessage($model, $user, $data['body'], false);

            // Cozuldu olarak isaretlenmis kayda yeni mesaj gelirse yeniden platformun dikkatine acilir.
            $model->forceFill([
                'status' => $model->status === 'resolved' ? 'new' : $model->status,
                'resolved_at' => $model->status === 'resolved' ? null : $model->resolved_at,
                'last_activity_at' => now(),
            ])->save();
        });

        return response()->json(['data' => $this->present($model->fresh())], 201);
    }

    private function addMessage(FeedbackTicket $ticket, User $author, string $body, bool $internal): FeedbackMessage
    {
        $message = new FeedbackMessage;
        $message->forceFill([
            'ticket_id' => $ticket->id,
            'user_id' => $author->id,
            'body' => trim($body),
            'is_internal' => $internal,
        ])->save();

        return $message;
    }

    private function present(FeedbackTicket $ticket): array
    {
        return [
            'id' => $ticket->id,
            'type' => $ticket->type,
            'subject' => $ticket->subject,
            'status' => $ticket->status,
            'unread' => (bool) $ticket->submitter_unread,
            'created_at' => $ticket->created_at?->toIso8601String(),
            'last_activity_at' => $ticket->last_activity_at?->toIso8601String(),
        ];
    }
}
