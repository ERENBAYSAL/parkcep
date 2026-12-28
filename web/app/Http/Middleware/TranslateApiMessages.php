<?php

namespace App\Http\Middleware;

use App\Support\TurkishText;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API yanitlarindaki kullaniciya gosterilen metinleri (message, errors) dogru Turkce karakterlerle yazar.
 * Kod, kimlik ve veri alanlarina dokunulmaz.
 */
class TranslateApiMessages
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response instanceof JsonResponse) {
            return $response;
        }

        $data = $response->getData(true);

        if (! is_array($data)) {
            return $response;
        }

        $changed = false;

        if (isset($data['message']) && is_string($data['message'])) {
            $fixed = TurkishText::fix($data['message']);
            $changed = $changed || $fixed !== $data['message'];
            $data['message'] = $fixed;
        }

        if (isset($data['errors']) && is_array($data['errors'])) {
            foreach ($data['errors'] as $field => $messages) {
                if (! is_array($messages)) {
                    continue;
                }

                foreach ($messages as $i => $message) {
                    if (is_string($message)) {
                        $fixed = TurkishText::fix($message);
                        $changed = $changed || $fixed !== $message;
                        $data['errors'][$field][$i] = $fixed;
                    }
                }
            }
        }

        if ($changed) {
            $response->setData($data);
        }

        return $response;
    }
}
