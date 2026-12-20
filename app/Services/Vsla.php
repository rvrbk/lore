<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Talks to the VSLA app's provisioning API: asks for a one-time link that lets one person start a new savings group.
 * Nothing is stored here.
 */
class Vsla
{
    public function isConfigured(): bool
    {
        return filled(config('services.vsla.url')) && filled(config('services.vsla.token'));
    }

    /**
     * @return array{link: string, email: string, group_name: ?string, expires_at: string}|array{error: string}
     */
    public function inviteGroup(string $email, ?string $groupName): array
    {
        try {
            $response = Http::withToken((string) config('services.vsla.token'))->acceptJson()->timeout(5)
                ->post(rtrim((string) config('services.vsla.url'), '/').'/api/provisioning/group-invitations', array_filter([
                    'email' => $email,
                    'group_name' => $groupName,
                ], fn ($value) => $value !== null && $value !== ''));
        } catch (Throwable) {
            return ['error' => 'VSLA did not answer.'];
        }

        if ($response->status() === 422) {
            return ['error' => (string) ($response->json('message') ?? 'VSLA refused that request.')];
        }

        if (! $response->successful()) {
            return ['error' => $response->status() === 401 ? 'VSLA refused the token. Check that PROVISIONING_TOKEN there matches VSLA_TOKEN here.' : 'VSLA did not answer.'];
        }

        return [
            'link' => (string) $response->json('link'),
            'email' => (string) $response->json('email'),
            'group_name' => $response->json('group_name'),
            'expires_at' => (string) $response->json('expires_at'),
        ];
    }
}
