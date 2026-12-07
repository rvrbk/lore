<?php

namespace App\Services;

use App\Models\LinkedInConnection;
use App\Models\SocialPost;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Publishes posts to LinkedIn company pages. Page posting needs LinkedIn's approval for the developer app
 * (Community Management API), and its token cannot be refreshed: the owner reconnects every 60 days.
 */
class LinkedIn
{
    private const SCOPE = 'w_organization_social';

    private const API = 'https://api.linkedin.com/rest';

    public function isConfigured(): bool
    {
        return filled(config('services.linkedin.client_id')) && filled(config('services.linkedin.client_secret'));
    }

    /** The company page a project posts to, if one is set. */
    public function pageFor(string $project): ?string
    {
        return config("services.linkedin.pages.{$project}") ?: null;
    }

    /** Whether Lore can publish this post itself; otherwise it is handed to the owner. */
    public function canPublish(SocialPost $post): bool
    {
        return $this->pageFor($post->project) !== null && $this->connectionFor($post)?->isUsable() === true;
    }

    /** Where the user goes to give permission. */
    public function consentUrl(string $state): string
    {
        return 'https://www.linkedin.com/oauth/v2/authorization?'.http_build_query([
            'response_type' => 'code',
            'client_id' => config('services.linkedin.client_id'),
            'redirect_uri' => route('social.linkedin.callback'),
            'state' => $state,
            'scope' => self::SCOPE,
        ]);
    }

    /**
     * Trades the code LinkedIn sent back for a token, or null when LinkedIn refuses.
     *
     * @return array{access_token: string, expires_in: int}|null
     */
    public function tokenFor(string $code): ?array
    {
        try {
            $response = Http::asForm()->timeout(15)->post('https://www.linkedin.com/oauth/v2/accessToken', [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'client_id' => config('services.linkedin.client_id'),
                'client_secret' => config('services.linkedin.client_secret'),
                'redirect_uri' => route('social.linkedin.callback'),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        return $response->successful() && filled($response->json('access_token'))
            ? ['access_token' => $response->json('access_token'), 'expires_in' => (int) $response->json('expires_in')]
            : null;
    }

    /**
     * Uploads the infographic and publishes the post on the project's page.
     *
     * @return string LinkedIn's id for the new post.
     *
     * @throws Throwable when LinkedIn does not accept it.
     */
    public function publish(SocialPost $post, string $png, string $altText): string
    {
        $connection = $this->connectionFor($post) ?? throw new RuntimeException('LinkedIn is not connected.');
        $author = 'urn:li:organization:'.$this->pageFor($post->project);

        try {
            $upload = $this->request($connection)
                ->post(self::API.'/images?action=initializeUpload', ['initializeUploadRequest' => ['owner' => $author]])
                ->throw()->json('value');

            Http::withToken($connection->access_token)->timeout(60)->withBody($png, 'image/png')->put($upload['uploadUrl'])->throw();

            return (string) $this->request($connection)->post(self::API.'/posts', [
                'author' => $author,
                'commentary' => $this->escape($post->body),
                'visibility' => 'PUBLIC',
                'distribution' => ['feedDistribution' => 'MAIN_FEED', 'targetEntities' => [], 'thirdPartyDistributionChannels' => []],
                'content' => ['media' => ['id' => $upload['image'], 'altText' => $altText]],
                'lifecycleState' => 'PUBLISHED',
                'isReshareDisabledByAuthor' => false,
            ])->throw()->header('x-restli-id');
        } catch (RequestException $exception) {
            if ($exception->response->status() === 401) {
                $connection->update(['needs_attention' => true]);
            }

            throw $exception;
        }
    }

    /** LinkedIn reads these characters as markup and cuts or rejects the text unless they are escaped. A "#word" stays a hashtag. */
    public function escape(string $text): string
    {
        return preg_replace('/[\\\\|{}@\[\]()<>*_~]|#(?![\p{L}\p{N}])/u', '\\\\$0', $text);
    }

    private function connectionFor(SocialPost $post): ?LinkedInConnection
    {
        return LinkedInConnection::where('user_id', $post->user_id)->first();
    }

    private function request(LinkedInConnection $connection): PendingRequest
    {
        return Http::withToken($connection->access_token)->timeout(30)->withHeaders([
            'Linkedin-Version' => (string) config('services.linkedin.version'),
            'X-Restli-Protocol-Version' => '2.0.0',
        ]);
    }
}
