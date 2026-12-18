<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Talks to Flowline's provisioning API: lists its organizations and asks for a one-time setup link
 * for an admin of one of them (or of a new one). Nothing is stored here.
 */
class Flowline
{
    public function isConfigured(): bool
    {
        return filled(config('services.flowline.url')) && filled(config('services.flowline.token'));
    }

    /**
     * @return list<array{id: int, name: string, users: int}>|null Null when Flowline did not answer.
     */
    public function organizations(): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }

        try {
            $response = $this->request()->get($this->url('/api/provisioning/organizations'));
        } catch (Throwable) {
            return null;
        }

        return $response->successful() && is_array($response->json('organizations')) ? $response->json('organizations') : null;
    }

    /**
     * @param  int|null  $organizationId  An existing organization, or null to make a new one called $organizationName.
     * @return array{link: string, organization: string, email: string, expires_at: string}|array{error: string}
     */
    public function inviteAdmin(?int $organizationId, ?string $organizationName, string $email): array
    {
        try {
            $response = $this->request()->post($this->url('/api/provisioning/admin-invitations'), array_filter([
                'email' => $email,
                'organization_id' => $organizationId,
                'organization_name' => $organizationId === null ? $organizationName : null,
            ], fn ($value) => $value !== null));
        } catch (Throwable) {
            return ['error' => 'Flowline did not answer.'];
        }

        if ($response->status() === 422) {
            return ['error' => (string) ($response->json('message') ?? 'Flowline refused that request.')];
        }

        if (! $response->successful()) {
            return ['error' => $response->status() === 401 ? 'Flowline refused the token. Check that PROVISIONING_TOKEN there matches FLOWLINE_TOKEN here.' : 'Flowline did not answer.'];
        }

        return [
            'link' => (string) $response->json('link'),
            'organization' => (string) $response->json('organization.name'),
            'email' => (string) $response->json('email'),
            'expires_at' => (string) $response->json('expires_at'),
        ];
    }

    private function request(): PendingRequest
    {
        return Http::withToken((string) config('services.flowline.token'))->acceptJson()->timeout(5);
    }

    private function url(string $path): string
    {
        return rtrim((string) config('services.flowline.url'), '/').$path;
    }
}
