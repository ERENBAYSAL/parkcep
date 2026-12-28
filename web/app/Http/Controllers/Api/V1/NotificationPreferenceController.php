<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\NotificationPreferenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Bildirim tercihleri: hangi kategori için uygulama içi ve/veya e-posta bildirimi alınacağı. */
class NotificationPreferenceController extends Controller
{
    public function __construct(private NotificationPreferenceService $preferences) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->preferences->listFor($request->user())]);
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'preferences' => ['required', 'array', 'min:1'],
            'preferences.*' => ['array'],
            'preferences.*.email' => ['sometimes', 'boolean'],
            'preferences.*.in_app' => ['sometimes', 'boolean'],
        ]);

        $allowed = array_keys($this->preferences->categoriesFor($user));

        foreach (array_keys($data['preferences']) as $key) {
            if (! in_array($key, $allowed, true)) {
                throw ValidationException::withMessages(['preferences' => ['Geçersiz bildirim kategorisi: '.$key]]);
            }
        }

        $this->preferences->save($user, $data['preferences']);

        AuditLog::record('account.notification_preferences_updated', $user, ['categories' => array_keys($data['preferences'])], $user->business_id, $user);

        return response()->json(['data' => $this->preferences->listFor($user)]);
    }
}
