<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'prompt_a_tool' => [
        // Base URL of Prompt a Tool and the shared bearer token (LORE_API_TOKEN there) for its daily AI call counts.
        'url' => env('PROMPT_A_TOOL_URL'),
        'token' => env('PROMPT_A_TOOL_TOKEN'),
    ],

    'flowline' => [
        // Base URL of Flowline and the shared bearer token (PROVISIONING_TOKEN there) for making admin setup links.
        'url' => env('FLOWLINE_URL'),
        'token' => env('FLOWLINE_TOKEN'),
    ],

    'vsla' => [
        // Base URL of the VSLA app and the shared bearer token (PROVISIONING_TOKEN there) for making sign-up links for new groups.
        'url' => env('VSLA_URL'),
        'token' => env('VSLA_TOKEN'),
    ],

    'google_analytics' => [
        // "Name:GA4 property id" pairs, comma separated, and the path to a service account JSON key with Viewer access.
        'properties' => env('GA_PROPERTIES'),
        'credentials' => env('GA_CREDENTIALS'),
        // GA4 measurement ID for the public landing page. Only rendered in production.
        'measurement_id' => env('GOOGLE_ANALYTICS_ID', 'G-VDCHVHY4X1'),
    ],

    'nwsfd' => [
        // Shared bearer token the nwsfd app uses to push the news it has harvested to Lore.
        'token' => env('NWSFD_TOKEN'),
    ],

    'verbeek_ug' => [
        // Shared bearer token verbeek.ug uses to push Showdown character requests to Lore as todo cards.
        'token' => env('VERBEEK_UG_TOKEN'),
    ],

    'news' => [
        // RSS feed whose headlines flash in the corner of the dashboard map.
        'feed' => env('NEWS_FEED_URL', 'https://feeds.bbci.co.uk/news/world/rss.xml'),
        // A second world news source and a tech news feed, mixed into the same ticker.
        'world_feed' => env('NEWS_WORLD_FEED_URL', 'https://www.theguardian.com/world/rss'),
        'tech_feed' => env('NEWS_TECH_FEED_URL', 'https://feeds.arstechnica.com/arstechnica/index'),
        // RSS feed with UFO sighting news, mixed into the same ticker. "when:2d" keeps it to the last two days, so the same old stories do not linger.
        'ufo_feed' => env('NEWS_UFO_FEED_URL', 'https://news.google.com/rss/search?q=UFO+OR+UAP+OR+%22unidentified+aerial%22+when:2d&hl=en-US&gl=US&ceid=US:en'),
        // More sources for variety, each a lane of its own in the ticker. A null tag shows as a plain headline.
        'extra_feeds' => [
            ['url' => 'https://www.aljazeera.com/xml/rss/all.xml', 'tag' => null],
            ['url' => 'https://feeds.npr.org/1001/rss.xml', 'tag' => null],
            ['url' => 'https://www.sciencedaily.com/rss/top.xml', 'tag' => 'Science'],
            ['url' => 'https://feeds.bbci.co.uk/news/technology/rss.xml', 'tag' => 'Tech'],
        ],
    ],

    'linkedin' => [
        // Developer app with the Community Management API. Redirect URI: /social/linkedin/callback.
        'client_id' => env('LINKEDIN_CLIENT_ID'),
        'client_secret' => env('LINKEDIN_CLIENT_SECRET'),
        // LinkedIn retires API versions after about a year; raise this when it does.
        'version' => env('LINKEDIN_API_VERSION', '202611'),
        // The numeric id of the company page each project posts to. The same id may be used more than once.
        'pages' => [
            'crowded-airport' => env('LINKEDIN_PAGE_CROWDED_AIRPORT'),
            'verbeek-ug' => env('LINKEDIN_PAGE_VERBEEK_UG'),
            'job-scout' => env('LINKEDIN_PAGE_JOB_SCOUT'),
            'flowline' => env('LINKEDIN_PAGE_FLOWLINE'),
        ],
        // When the day's posts go out (comma-separated, two a day), in the app's time zone.
        'post_times' => env('LINKEDIN_POST_TIMES', '09:00,18:00'),
    ],

    'google' => [
        // OAuth client (type "Web application") that lets Pointy put bookings in Google Calendar. Redirect URI: /pointy/google/callback.
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    ],

    'pointy' => [
        // Pointy's scheduling emails go out from this address (the mail transport itself is set with the MAIL_* variables).
        'from' => env('POINTY_FROM_ADDRESS', 'pointy@verbeek.ug'),
        'from_name' => env('POINTY_FROM_NAME', 'Pointy'),
        // Where new and cancelled bookings are announced; leave empty to only email the guest.
        'owner_email' => env('POINTY_OWNER_EMAIL'),
        // Your permanent Google Meet room, used by every meeting type that does not have its own link.
        'meet_url' => env('POINTY_MEET_URL'),
    ],

    'deploy' => [
        // Lets the Deploy page queue a git pull + rebuild that the scheduler runs. Only enable on the server.
        'enabled' => env('DEPLOY_ENABLED', false),
        // Seconds between the attempts of the post-deploy check that the site answers again.
        'smoke_retry_seconds' => env('DEPLOY_SMOKE_RETRY_SECONDS', 5),
    ],

    'github' => [
        // Token with repo + workflow scope; lets Lore add the deploy-on-push workflow and secret to a site's repository.
        'token' => env('GITHUB_DEPLOY_TOKEN'),
    ],

    'telegram' => [
        // Bot token from @BotFather and the id of the chat that should receive reminders.
        'token' => env('TELEGRAM_BOT_TOKEN'),
        // Only used once, by the migration that connected the first user. Chats now live on the users.
        'chat_id' => env('TELEGRAM_CHAT_ID'),
    ],

    'monitor_alerts' => [
        // Slack/Discord/ntfy-style webhook that receives {"text": ..., "content": ...} when an app goes down or recovers.
        'webhook' => env('MONITOR_ALERT_WEBHOOK'),
    ],

    'anthropic' => [
        // Used by the prospect search, which asks Claude to research companies on the web.
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('PROSPECTS_MODEL', 'claude-opus-5-5'),
        // How many companies one search may save.
        'max_candidates' => env('PROSPECTS_MAX_CANDIDATES', 5),
        // Search every Monday morning without being asked. Off by default: every search costs API credits.
        'weekly_search' => env('PROSPECTS_WEEKLY_SEARCH', false),
    ],

];
