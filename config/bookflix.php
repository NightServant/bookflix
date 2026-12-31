<?php

use App\Admin\WorkQueue\ClassificationWorkQueueSource;
use App\Admin\WorkQueue\DuplicateWorkQueueSource;
use App\Admin\WorkQueue\IngestionWorkQueueSource;
use App\Admin\WorkQueue\ReadingFilesWorkQueueSource;
use App\Admin\WorkQueue\ReportWorkQueueSource;
use App\Catalog\Providers\AniList\AniListProvider;
use App\Catalog\Providers\ComicVine\ComicVineProvider;
use App\Catalog\Providers\Gutenberg\GutenbergProvider;
use App\Catalog\Providers\Hardcover\HardcoverProvider;
use App\Catalog\Providers\MangaDex\MangaDexProvider;
use App\Catalog\Providers\MangaUpdates\MangaUpdatesProvider;
use App\Catalog\Providers\Metron\MetronProvider;
use App\Catalog\Providers\OpenLibrary\OpenLibraryProvider;
use App\Catalog\Providers\StandardEbooks\StandardEbooksProvider;
use App\Harvest\Adapters\DigitalComicMuseumAdapter;
use App\Harvest\Adapters\GutenbergAdapter;
use App\Harvest\Adapters\StandardEbooksAdapter;
use App\Harvest\HarvestWorkQueueSource;
use App\Licensing\LicenseWorkQueueSource;
use App\Platforms\CreatorApplicationWorkQueueSource;

// The origin (scheme, host, port) of the S3 endpoint, when the reader or export disk is the bucket.
$bucketParts = in_array('s3', [env('BOOKFLIX_READER_DISK', 'local'), env('BOOKFLIX_EXPORT_DISK', 'local')], true) ? parse_url((string) env('AWS_ENDPOINT')) : false;
$bucketOrigin = is_array($bucketParts) && isset($bucketParts['scheme'], $bucketParts['host'])
    ? $bucketParts['scheme'].'://'.$bucketParts['host'].(isset($bucketParts['port']) ? ':'.$bucketParts['port'] : '')
    : null;

return [

    /*
    |--------------------------------------------------------------------------
    | Supported Languages
    |--------------------------------------------------------------------------
    |
    | ISO 639-1 codes a reader can pick as a preferred language.
    |
    */

    'languages' => ['en', 'ja', 'ko', 'zh', 'fr', 'de', 'es', 'it', 'pt', 'ru'],

    /*
    |--------------------------------------------------------------------------
    | Avatar Upload Limit
    |--------------------------------------------------------------------------
    |
    | Maximum avatar size in kilobytes.
    |
    */

    'avatar_max_kb' => 2048,

    /*
    |--------------------------------------------------------------------------
    | Avatar Disk
    |--------------------------------------------------------------------------
    |
    | Disk holding uploaded avatars. Must be publicly readable; kept separate
    | from the default disk so Livewire temporary uploads stay private.
    |
    */

    'avatar_disk' => env('BOOKFLIX_AVATAR_DISK', 'public'),

    /*
    |--------------------------------------------------------------------------
    | Primary Navigation
    |--------------------------------------------------------------------------
    |
    | Rendered by the desktop header and the mobile bottom nav. `active` lists
    | the route name patterns that mark the item as current; `desktop => false`
    | leaves it out of the desktop header (the palette trigger covers it there);
    | `mobile => false` leaves it out of the phone bottom bar;
    | `requires => 'ai'` shows the item only while AI is on (App\Support\PrimaryNavigation). Ask is not an item: it is the
    | floating button on Home.
    |
    */

    'navigation' => [
        ['label' => 'Home', 'icon' => 'home', 'route' => 'home', 'active' => ['home']],
        ['label' => 'Discover', 'icon' => 'globe-alt', 'route' => 'discover', 'active' => ['discover', 'explore.*']],
        ['label' => 'Search', 'icon' => 'magnifying-glass', 'route' => 'search', 'active' => ['search'], 'desktop' => false],
        ['label' => 'Library', 'icon' => 'book-open', 'route' => 'library.index', 'active' => ['library.*', 'collections.*', 'history.*']],
        ['label' => 'Profile', 'icon' => 'user', 'route' => 'profile.show', 'active' => ['profile.show', 'settings.edit', 'profile.edit', 'security.edit', 'privacy.edit', 'preferences.edit']],
    ],

    /*
    |--------------------------------------------------------------------------
    | Official Platforms
    |--------------------------------------------------------------------------
    |
    | Where a story is published officially (App\Platforms\PlatformRegistry). A
    | platform is shown to readers only when `confirmed` is true; until then no
    | page, notice or email names it, whatever `platform_links` holds. Turning one
    | on needs its row in the Phase 9 ledger filled in by the owner first.
    |
    | `url_patterns` are the platform's own hosts (a subdomain counts): a link on
    | any other host is never rendered. `feed_url_template` is an official feed
    | with `{series}` for the series, and stays null until one is confirmed; new
    | episodes are never read from a platform's pages.
    |
    */

    // TODO(owner): host list unverified until the research step in the ledger (docs/superpowers/plans/mp2-phase-9-ledger.md).
    'platforms' => [
        'webtoon' => ['name' => 'Webtoon', 'confirmed' => false, 'url_patterns' => ['webtoons.com'], 'feed_url_template' => null],
        'tapas' => ['name' => 'Tapas', 'confirmed' => false, 'url_patterns' => ['tapas.io'], 'feed_url_template' => null],
        'tappytoon' => ['name' => 'Tappytoon', 'confirmed' => false, 'url_patterns' => ['tappytoon.com'], 'feed_url_template' => null],
        'lezhin' => ['name' => 'Lezhin', 'confirmed' => false, 'url_patterns' => ['lezhin.com', 'lezhinus.com'], 'feed_url_template' => null],
        'manta' => ['name' => 'Manta', 'confirmed' => false, 'url_patterns' => ['manta.net'], 'feed_url_template' => null],
        'manga-plus' => ['name' => 'MANGA Plus', 'confirmed' => false, 'url_patterns' => ['mangaplus.shueisha.co.jp'], 'feed_url_template' => null],
        'shonen-jump' => ['name' => 'Shonen Jump', 'confirmed' => false, 'url_patterns' => ['viz.com'], 'feed_url_template' => null],
        'k-manga' => ['name' => 'K Manga', 'confirmed' => false, 'url_patterns' => ['kmanga.kodansha.com'], 'feed_url_template' => null],
        'comikey' => ['name' => 'Comikey', 'confirmed' => false, 'url_patterns' => ['comikey.com'], 'feed_url_template' => null],
        'globalcomix' => ['name' => 'GlobalComix', 'confirmed' => false, 'url_patterns' => ['globalcomix.com'], 'feed_url_template' => null],
        'marvel-unlimited' => ['name' => 'Marvel Unlimited', 'confirmed' => false, 'url_patterns' => ['marvel.com'], 'feed_url_template' => null],
        'dc-universe-infinite' => ['name' => 'DC Universe Infinite', 'confirmed' => false, 'url_patterns' => ['dcuniverseinfinite.com'], 'feed_url_template' => null],
        'kindle-comixology' => ['name' => 'Kindle / comiXology', 'confirmed' => false, 'url_patterns' => ['comixology.com', 'read.amazon.com'], 'feed_url_template' => null],
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin Navigation
    |--------------------------------------------------------------------------
    |
    | The admin sidebar's five destinations (layouts/admin, A6), each a link to
    | its first page. `active` lists the route name patterns of the whole group
    | (the destination is current on any of them); `count` lists the figures in
    | App\Admin\AdminCounts summed into its badge. `tabs` are the group's pages,
    | shown as link tabs above each of them (x-admin.tabs): every page keeps
    | its own URL, so old bookmarks open the same page (D2-9).
    |
    | `admin_work_queue_sources` feed the Overview's work queue (App\Admin\WorkQueue,
    | A5). A later phase adds rows by appending its own WorkQueueSource here.
    |
    */

    'admin_navigation' => [
        ['label' => 'Overview', 'icon' => 'squares-2x2', 'route' => 'admin.index', 'active' => ['admin.index'], 'tabs' => []],
        ['label' => 'Catalog', 'icon' => 'book-open', 'route' => 'admin.media.index', 'active' => ['admin.media.*', 'admin.content', 'admin.content.*', 'admin.staff-picks', 'admin.applications', 'admin.licenses', 'admin.licenses.*'], 'tabs' => [
            ['label' => 'Media', 'route' => 'admin.media.index', 'active' => ['admin.media.*']],
            ['label' => 'Reading files', 'route' => 'admin.content', 'active' => ['admin.content', 'admin.content.*']],
            ['label' => 'Staff picks', 'route' => 'admin.staff-picks', 'active' => ['admin.staff-picks']],
            ['label' => 'Applications', 'route' => 'admin.applications', 'active' => ['admin.applications']],
            ['label' => 'Licences', 'route' => 'admin.licenses', 'active' => ['admin.licenses', 'admin.licenses.*']],
        ]],
        ['label' => 'Review', 'icon' => 'rectangle-group', 'route' => 'admin.duplicates', 'active' => ['admin.duplicates', 'admin.classifications'], 'count' => ['duplicates', 'classifications'], 'tabs' => [
            ['label' => 'Duplicates', 'route' => 'admin.duplicates', 'active' => ['admin.duplicates'], 'count' => ['duplicates']],
            ['label' => 'Classification', 'route' => 'admin.classifications', 'active' => ['admin.classifications'], 'count' => ['classifications']],
        ]],
        ['label' => 'Operations', 'icon' => 'arrow-path', 'route' => 'admin.providers', 'active' => ['admin.providers', 'admin.models', 'admin.models.*'], 'tabs' => [
            ['label' => 'Sync', 'route' => 'admin.providers', 'active' => ['admin.providers']],
            ['label' => 'Models', 'route' => 'admin.models', 'active' => ['admin.models', 'admin.models.*']],
        ]],
        ['label' => 'People', 'icon' => 'users', 'route' => 'admin.users', 'active' => ['admin.users', 'admin.moderation'], 'count' => ['reports'], 'tabs' => [
            ['label' => 'Users', 'route' => 'admin.users', 'active' => ['admin.users']],
            ['label' => 'Reports', 'route' => 'admin.moderation', 'active' => ['admin.moderation'], 'count' => ['reports']],
        ]],
    ],

    'admin_work_queue_sources' => [
        DuplicateWorkQueueSource::class,
        ClassificationWorkQueueSource::class,
        ReportWorkQueueSource::class,
        IngestionWorkQueueSource::class,
        ReadingFilesWorkQueueSource::class,
        HarvestWorkQueueSource::class,
        LicenseWorkQueueSource::class,
        CreatorApplicationWorkQueueSource::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Reader
    |--------------------------------------------------------------------------
    |
    | Reading files (Phase 9). `disk` is private (storage/app/private by default):
    | files are only reachable through signed URLs that last `url_ttl_minutes`.
    | `archive` bounds what an EPUB or CBZ may unpack to (entries, total size,
    | and the ratio to its compressed size) so a zip bomb cannot harm the server;
    | `max_page_mb` refuses a single comic page whose declared size is above it.
    | `upload` caps a reader's own files (megabytes per format, a total quota and
    | uploads per hour); `mobi_mb` covers MOBI, AZW3 and KF8, and `fb2_mb` a
    | FictionBook file, which is plain XML and so larger than its EPUB. `cbr` names the tools that unpack RAR comics, run with a
    | timeout. `fetch` caps a public-domain file downloaded from a provider.
    | `session_gap_minutes` is how long after a save the reader's next one still
    | belongs to the same reading session (one history row, one signal).
    |
    */

    'storage' => [
        // How long a presigned link to a file in the private bucket lives (the signed route that issues it has already checked who is asking).
        'link_minutes' => (int) env('BOOKFLIX_STORAGE_LINK_MINUTES', 5),
        // The origin of the bucket when files are served from one: the reader page may fetch book files from there, and from nowhere else (see SetContentSecurityPolicy).
        // Null when the reader and export disks are local, so the policy is unchanged.
        'bucket_origin' => $bucketOrigin,
    ],

    'reader' => [
        'disk' => env('BOOKFLIX_READER_DISK', 'local'),
        'url_ttl_minutes' => 10,
        // Guests reading verified public-domain books (P7-R13): file and comic-page requests a minute, per address. Signed-in readers have 600.
        'guest_per_minute' => 120,
        'session_gap_minutes' => 10,
        'archive' => [
            'max_entries' => 2000,
            'max_uncompressed_mb' => 1024,
            'max_ratio' => 100,
            'max_page_mb' => 50,
        ],
        'upload' => [
            'epub_mb' => 100,
            'mobi_mb' => 100,
            'fb2_mb' => 50,
            'pdf_mb' => 200,
            'cbz_mb' => 500,
            'quota_mb' => 2048,
            // Attempts an hour, refused ones included (P7-R6: 50, so a batch fits); a selection holds at most `max_batch` files.
            'per_hour' => 50,
            'max_batch' => 25,
        ],
        'cbr' => [
            'unar_path' => env('BOOKFLIX_UNAR_PATH', 'unar'),
            'bsdtar_path' => env('BOOKFLIX_BSDTAR_PATH', 'bsdtar'),
            'timeout_seconds' => 120,
        ],
        'fetch' => [
            'max_mb' => 100,
            // Seconds between two requests to one provider host, across every worker (Project Gutenberg's robot policy waits 2 s between files).
            'pace_seconds' => (float) env('BOOKFLIX_FETCH_PACE_SECONDS', 2),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Collections
    |--------------------------------------------------------------------------
    |
    | The most stories one collection may hold. A collection page lists them all
    | in one reorderable list, so the page stays bounded. `max_per_reader` is how
    | many collections one reader may keep, so the lists of them stay bounded too.
    |
    */

    'collections' => [
        'max_items' => 300,
        'max_per_reader' => 200,
    ],

    /*
    |--------------------------------------------------------------------------
    | Library Writes
    |--------------------------------------------------------------------------
    |
    | How many changes one reader may make to their library in a minute through
    | the pages (status, favorite, progress, rating, collections and the stories
    | in them), counted together for all of them. Looking is not limited.
    |
    */

    'library' => [
        'writes_per_minute' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Content Security Policy
    |--------------------------------------------------------------------------
    |
    | Every page answers with a policy that allows only this site's own scripts
    | (plus a per-request nonce) and blocks framing. `enabled` turns it off, and
    | `report_only` sends it as a report-only header, so a browser logs what it
    | would block without blocking it; use that to try a change safely.
    |
    */

    'csp' => [
        'enabled' => env('BOOKFLIX_CSP_ENABLED', true),
        'report_only' => env('BOOKFLIX_CSP_REPORT_ONLY', false),
    ],

    'privacy' => [

        /*
        | Days a deactivated account is kept before it is permanently deleted.
        */

        'deactivated_retention_days' => (int) env('BOOKFLIX_DEACTIVATED_RETENTION_DAYS', 30),

        /*
        | Days before that deletion the reader is emailed that it is coming: with 30 and 1, on day 29 (P3-R24). The purge waits for the email,
        | so an account is never deleted without it.
        */

        'deletion_notice_days' => 1,

        /*
        | Days a new-episode notice is kept, read or not. `bookflix:check-new-episodes` deletes the older ones.
        */

        'notice_days' => 90,

        /*
        | Ask chats (P3-R25): a chat not used for `chat_archive_days` is archived, and an archived chat, archived by the reader or by this rule,
        | is deleted `chat_delete_days` after it was archived unless the reader restores it. `bookflix:prune-chats` runs both daily.
        */

        'chat_archive_days' => 90,
        'chat_delete_days' => 30,

        /*
        | Logs that only grow (P3-R26): `model:prune` deletes rows older than these each day. Search history and AI token counts are short;
        | activity events feed recommendations, so they are kept for a year.
        */

        'search_days' => 90,
        'ai_usage_days' => 90,
        'interaction_days' => 365,

    ],

    /*
    |--------------------------------------------------------------------------
    | Legal
    |--------------------------------------------------------------------------
    |
    | What the privacy policy (/privacy) and the terms (/terms) say, written from
    | the data inventory in docs/superpowers/plans/mp2-phase-3-ledger.md. The
    | operator, contact address and hosting provider are the owner's to set:
    | they stay null until then and the pages leave them out. `collected` is
    | the inventory, one group per kind of data, with the tables it covers
    | (tests/Feature/Legal/DataInventoryTest.php fails when a table that points
    | at an account is in no group). `kept` takes placeholders the pages fill
    | from config, so a number of days is written in one place only. The text
    | is English source text, translated where it is shown. `ai_sends` is what
    | the AI service receives, shown in Settings and in the policy.
    |
    */

    'legal' => [
        // An empty value in .env (`BOOKFLIX_LEGAL_OPERATOR=`, as .env.example ships it) means unset. The contact address falls back to
        // the address the owner published for Bookflix (P3-R20); the policy and the terms show it, and the law the pages follow is
        // Philippine law (P3-R21).
        'operator_name' => env('BOOKFLIX_LEGAL_OPERATOR') ?: null,
        'contact_email' => env('BOOKFLIX_LEGAL_CONTACT_EMAIL') ?: 'bookflixadmin@gmail.com',
        'hosting_provider' => env('BOOKFLIX_LEGAL_HOSTING') ?: null,
        'updated_at' => '2026-12-30',

        'collected' => [
            [
                'key' => 'account',
                'title' => 'Your account',
                'what' => 'Your name, email address and password (stored only as a one-way hash), your two-factor and passkey details if you set them up, and whether the account is deactivated.',
                'why' => 'To sign you in, keep the account secure and send the emails you ask for, such as verifying your address or resetting your password.',
                'kept' => 'Until the account is deleted, :purge_days days after you deactivate it. On day :notice_day you get an email saying the deletion is about to happen. A password reset link stops working after :reset_minutes minutes.',
                'tables' => ['users', 'password_reset_tokens', 'passkeys'],
            ],
            [
                'key' => 'sessions',
                'title' => 'Sign-in sessions',
                'what' => 'For each device you are signed in on: its IP address and browser (user agent).',
                'why' => 'To keep you signed in and to protect the account.',
                'kept' => 'A session ends :session_minutes minutes after your last visit. All of them end when you deactivate the account.',
                'tables' => ['sessions'],
            ],
            [
                'key' => 'profile',
                'title' => 'Profile and preferences',
                'what' => 'Your avatar, headline, bio, country if you set it, reading languages and length, the genres and themes you pick, your privacy, email and AI switches, and whether you confirmed you are an adult to see mature titles.',
                'why' => 'To show your profile and to shape the catalog and suggestions to what you asked for. Your country decides which licensed stories you can read, and which helplines Ask lists if you need one.',
                'kept' => 'Until you change it or the account is deleted.',
                'tables' => ['profiles', 'user_preferences'],
            ],
            [
                'key' => 'library',
                'title' => 'Library, collections and ratings',
                'what' => 'The stories on your shelves, your collections and the scores you give.',
                'why' => 'So your library is there when you come back. Ratings also count toward each story\'s score.',
                'kept' => 'Until you remove them or the account is deleted.',
                'tables' => ['user_library', 'collections', 'collection_items', 'ratings'],
            ],
            [
                'key' => 'reading',
                'title' => 'Reading activity',
                'what' => 'Where you are in each book, your bookmarks and highlights with their notes, your reading sessions (when, for how long, how far), and with Personalization on, the stories you open and save.',
                'why' => 'To take you back to your page and to your bookmarks and notes, show your reading history and, with Personalization on, suggest what to read next.',
                'kept' => 'Reading progress and history stay until the account is deleted, and bookmarks and notes until you remove them or the account is deleted. Activity is deleted after :interaction_days days. Turning Personalization off stops new activity from being recorded.',
                'tables' => ['reading_progress', 'reading_history', 'reader_annotations', 'user_interactions'],
            ],
            [
                'key' => 'follows',
                'title' => 'Followed series',
                'what' => 'The series you follow on an official platform, the last episode you told us you finished, the episode you last opened from here, whether to notify you, and the notices we sent.',
                'why' => 'To take you to the next episode and tell you when a new one is out.',
                'kept' => 'Until you unfollow the series or the account is deleted. Notices are deleted after :notice_days days.',
                'tables' => ['user_follows', 'notifications'],
            ],
            [
                'key' => 'searches',
                'title' => 'Searches',
                'what' => 'The words you search for, the filters, how many results came back, and a keyed code for the browsing session. With Personalization off, a search is saved without your account.',
                'why' => 'To make search better and to spot searches that find nothing.',
                'kept' => 'Deleted after :search_days days. If the account is deleted first, they stay until then without any link to you.',
                'tables' => ['search_queries'],
            ],
            [
                'key' => 'recommendations',
                'title' => 'Recommendations',
                'what' => 'The suggestions made for you, whether you opened them, and the rows used to rank them.',
                'why' => 'To suggest stories and to learn which suggestions help.',
                'kept' => 'Suggestions are deleted after :recommendation_days days. The ranking rows stay until the account is deleted.',
                'tables' => ['recommendations', 'recommendation_events', 'ltr_candidates', 'ltr_scores'],
            ],
            [
                'key' => 'applications',
                'title' => 'Publishing applications',
                'what' => 'What you type into the Publish on Bookflix form: your name, email address, your work, its links and the rights you hold, and the note an admin makes about it.',
                'why' => 'To read your application and answer it by email.',
                'kept' => 'Until you ask for it to be deleted, at the contact address below. It is not tied to an account, so deleting an account does not delete it.',
                'tables' => ['creator_applications'],
            ],
            [
                'key' => 'community',
                'title' => 'Reviews and reports',
                'what' => 'Reviews you write and reports you send about a story or review.',
                'why' => 'To show your reviews to other readers and to act on reports.',
                'kept' => 'Until you delete them or the account is deleted.',
                'tables' => ['reviews', 'reports'],
            ],
            [
                'key' => 'assistant',
                'title' => 'Ask conversations',
                'what' => 'Your messages to Ask, its replies, and the names of files you attach. The attached files themselves are deleted within an hour.',
                'why' => 'So you can go back to a conversation.',
                'kept' => 'A chat you have not used for :chat_archive_days days is archived. An archived chat is deleted :chat_delete_days days after it was archived, unless you restore it first. You can delete a chat yourself at any time, and all of them go when the account is deleted.',
                'tables' => ['assistant_conversations', 'assistant_messages'],
            ],
            [
                'key' => 'uploads',
                'title' => 'Uploaded books',
                'what' => 'The files you upload to read, with their title and format.',
                'why' => 'So you can read your own files in Bookflix. Only you can open them.',
                'kept' => 'Until you delete them or the account is deleted.',
                'tables' => ['content_sources'],
            ],
            [
                'key' => 'ai_usage',
                'title' => 'AI usage counts',
                'what' => 'Which AI feature you used, the model, and how many tokens it took. No text.',
                'why' => 'To keep each reader within the daily AI limit and to watch the cost.',
                'kept' => 'Deleted after :ai_usage_days days. If the account is deleted first, they stay until then without any link to you.',
                'tables' => ['ai_usage'],
            ],
            [
                'key' => 'admin',
                'title' => 'Admin actions',
                'what' => 'For admin accounts only: which admin verified a file, merged a duplicate, hid an outside review, checked a classification, approved a licence or handled a report.',
                'why' => 'So catalog and moderation decisions can be traced.',
                'kept' => 'With the catalog record. The link to the admin is removed when that account is deleted.',
                'tables' => ['duplicate_candidates', 'external_reviews', 'media_dewey_classes', 'content_licenses'],
            ],
        ],

        'ai_sends' => [
            ['feature' => 'Ask:', 'sends' => 'your message and the stories it finds. Titles from your library go along only when you turn on Use my library.'],
            ['feature' => 'Search:', 'sends' => 'while Bookflix AI is on, the words you search for go to the AI service so it can understand the query. This applies to every signed-in reader and has no separate switch.'],
            ['feature' => 'Summaries:', 'sends' => 'a story\'s public description.'],
            ['feature' => 'Explanations:', 'sends' => 'the public details of the two stories and why one was suggested.'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Licensing
    |--------------------------------------------------------------------------
    |
    | `countries` are the 249 assigned ISO 3166-1 alpha-2 codes, the only ones a
    | reader's country or a licence may name (App\Licensing\Countries has their
    | English names). An expiring licence reaches the admin queue and the admins
    | `warn_days` before it ends.
    |
    */

    'licensing' => [
        // Where signed agreements are kept: the private `licenses` disk, or `s3`.
        'disk' => env('BOOKFLIX_LICENSE_DISK', 'licenses'),
        'warn_days' => (int) env('BOOKFLIX_LICENSE_WARN_DAYS', 21),
        'countries' => [
            'AD', 'AE', 'AF', 'AG', 'AI', 'AL', 'AM', 'AO', 'AQ', 'AR', 'AS', 'AT', 'AU', 'AW', 'AX', 'AZ', 'BA', 'BB', 'BD', 'BE',
            'BF', 'BG', 'BH', 'BI', 'BJ', 'BL', 'BM', 'BN', 'BO', 'BQ', 'BR', 'BS', 'BT', 'BV', 'BW', 'BY', 'BZ', 'CA', 'CC', 'CD',
            'CF', 'CG', 'CH', 'CI', 'CK', 'CL', 'CM', 'CN', 'CO', 'CR', 'CU', 'CV', 'CW', 'CX', 'CY', 'CZ', 'DE', 'DJ', 'DK', 'DM',
            'DO', 'DZ', 'EC', 'EE', 'EG', 'EH', 'ER', 'ES', 'ET', 'FI', 'FJ', 'FK', 'FM', 'FO', 'FR', 'GA', 'GB', 'GD', 'GE', 'GF',
            'GG', 'GH', 'GI', 'GL', 'GM', 'GN', 'GP', 'GQ', 'GR', 'GS', 'GT', 'GU', 'GW', 'GY', 'HK', 'HM', 'HN', 'HR', 'HT', 'HU',
            'ID', 'IE', 'IL', 'IM', 'IN', 'IO', 'IQ', 'IR', 'IS', 'IT', 'JE', 'JM', 'JO', 'JP', 'KE', 'KG', 'KH', 'KI', 'KM', 'KN',
            'KP', 'KR', 'KW', 'KY', 'KZ', 'LA', 'LB', 'LC', 'LI', 'LK', 'LR', 'LS', 'LT', 'LU', 'LV', 'LY', 'MA', 'MC', 'MD', 'ME',
            'MF', 'MG', 'MH', 'MK', 'ML', 'MM', 'MN', 'MO', 'MP', 'MQ', 'MR', 'MS', 'MT', 'MU', 'MV', 'MW', 'MX', 'MY', 'MZ', 'NA',
            'NC', 'NE', 'NF', 'NG', 'NI', 'NL', 'NO', 'NP', 'NR', 'NU', 'NZ', 'OM', 'PA', 'PE', 'PF', 'PG', 'PH', 'PK', 'PL', 'PM',
            'PN', 'PR', 'PS', 'PT', 'PW', 'PY', 'QA', 'RE', 'RO', 'RS', 'RU', 'RW', 'SA', 'SB', 'SC', 'SD', 'SE', 'SG', 'SH', 'SI',
            'SJ', 'SK', 'SL', 'SM', 'SN', 'SO', 'SR', 'SS', 'ST', 'SV', 'SX', 'SY', 'SZ', 'TC', 'TD', 'TF', 'TG', 'TH', 'TJ', 'TK',
            'TL', 'TM', 'TN', 'TO', 'TR', 'TT', 'TV', 'TW', 'TZ', 'UA', 'UG', 'UM', 'US', 'UY', 'UZ', 'VA', 'VC', 'VE', 'VG', 'VI',
            'VN', 'VU', 'WF', 'WS', 'YE', 'YT', 'ZA', 'ZM', 'ZW',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Crisis Resources
    |--------------------------------------------------------------------------
    |
    | Shown by Ask when a message reads as a person saying they may harm
    | themselves (App\Ai\Safety\SafetyCheck, App\Ai\Safety\CrisisResources).
    | Keyed by ISO 3166-1 alpha-2 region, read from the browser language; a
    | region without an entry gets `default` only, and every reply ends with
    | `default` (a helpline directory). Each entry was read from the service's
    | own page, which is its `url`, on the date in the comment; never type a
    | number from memory. A region whose page could not be read is left out.
    |
    */

    // TODO(owner): review this list and the date before launch; update it when a service changes.
    'crisis_resources_reviewed_at' => '2026-12-03',

    'crisis_resources' => [
        'US' => [
            // source read 2026-12-03
            ['name' => '988 Suicide & Crisis Lifeline', 'contact' => 'Call or text 988', 'url' => 'https://988lifeline.org/'],
        ],
        'CA' => [
            // source read 2026-12-03
            ['name' => '9-8-8: Suicide Crisis Helpline', 'contact' => 'Call or text 9-8-8', 'url' => 'https://988.ca/'],
        ],
        'GB' => [
            // source read 2026-12-03
            ['name' => 'Samaritans', 'contact' => 'Call 116 123, free from any phone', 'url' => 'https://www.samaritans.org/how-we-can-help/contact-samaritan/'],
        ],
        'IE' => [
            // source read 2026-12-03 (samaritans.org/ireland/how-we-can-help/contact-samaritan/ redirects to this page)
            ['name' => 'Samaritans', 'contact' => 'Call 116 123, free from any phone', 'url' => 'https://www.samaritans.org/how-we-can-help/contact-samaritan/'],
        ],
        'AU' => [
            // source read 2026-12-03
            ['name' => 'Lifeline Australia', 'contact' => 'Call 13 11 14 or text 0477 13 11 14', 'url' => 'https://www.lifeline.org.au/'],
        ],
        'NZ' => [
            // source read 2026-12-03
            ['name' => '1737', 'contact' => 'Call or text 1737', 'url' => 'https://1737.org.nz/'],
        ],
        'default' => [
            // source read 2026-12-03 (a public service by ThroughLine; IASP's crisis centres page points to it)
            ['name' => 'Find A Helpline', 'contact' => 'Find a helpline in your country', 'url' => 'https://findahelpline.com/'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Data Export
    |--------------------------------------------------------------------------
    |
    | "Export my data" (Settings, Privacy) writes one zip per reader to `disk` and
    | emails a signed link that works for `link_hours`. The disk holds a reader's
    | whole history: it must be private, and a public disk is refused. A file is
    | deleted after `retention_days`, and a reader may ask again after
    | `cooldown_minutes`.
    |
    */

    'exports' => [
        'disk' => env('BOOKFLIX_EXPORT_DISK', 'local'),
        'link_hours' => 24,
        'retention_days' => 7,
        'cooldown_minutes' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Social
    |--------------------------------------------------------------------------
    |
    | Per-hour limits for reviews, reports and collection copies, and the review
    | summary thresholds.
    |
    */

    'social' => [
        'reviews_per_hour' => 10,
        'reports_per_hour' => 10,
        // A story's "What readers say" summary needs this many qualifying reviews, and is rebuilt this long after the first change (a burst makes one job).
        'review_summary_min_reviews' => 5,
        'review_summary_delay_minutes' => 10,
        'collection_clones_per_hour' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Outside Reviews
    |--------------------------------------------------------------------------
    |
    | Reviews and ratings read from the providers' official APIs (P10-R20). `outside_enabled` switches the
    | nightly run (`bookflix:refresh-outside-reviews`); it is off until
    | each source's terms are confirmed. A story's outside data is refreshed when it is `outside_stale_days` old.
    |
    */

    'reviews' => [
        'outside_enabled' => (bool) env('BOOKFLIX_OUTSIDE_REVIEWS_ENABLED', false),
        'outside_stale_days' => 30,
        // Each source's own rating scale: ratings are stored 0 to 100 and shown back on the scale the source uses.
        'outside_scales' => ['anilist' => 100, 'hardcover' => 5, 'mangaupdates' => 10, 'openlibrary' => 5],
    ],

    /*
    |--------------------------------------------------------------------------
    | Metadata Providers
    |--------------------------------------------------------------------------
    |
    | Providers stay disabled until their terms are reviewed. `enabled` here is
    | only the value the seeder gives a new source; afterwards the
    | `external_sources.enabled` column is the one source of truth. The user
    | agent identifies the project, never a person, on every provider request.
    |
    | `rate_per_minute` counts page jobs, not HTTP requests: an AniList page is
    | one request, an Open Library page is ten works at several requests each.
    | `max_pages_per_run` bounds one sync; the next run resumes where it stopped.
    | `allowed_hosts` are the only hosts whose https cover and source URLs are kept.
    | `cover_redirect_hosts` are hosts (and their subdomains) the cover proxy may
    | follow a redirect to, only from a cover on an allowed host.
    | A provider whose `class` is null is not built yet: its source is seeded but
    | never synced, listed, or allowed for covers.
    |
    */

    'provider_user_agent' => env('BOOKFLIX_PROVIDER_USER_AGENT', 'Bookflix/0.1 (+https://github.com/NightServant/bookflix)'),

    'providers' => [

        'openlibrary' => [
            'class' => OpenLibraryProvider::class,
            'enabled' => (bool) env('BOOKFLIX_OPENLIBRARY_ENABLED', false),
            'rate_per_minute' => 2,
            'max_pages_per_run' => 20,
            'allowed_hosts' => ['openlibrary.org', 'covers.openlibrary.org'],
            // A cover URL answers with a redirect to the Internet Archive (archive.org, then one of its iaNNNNNN.us.archive.org hosts).
            'cover_redirect_hosts' => ['archive.org'],
        ],

        'anilist' => [
            'class' => AniListProvider::class,
            'enabled' => (bool) env('BOOKFLIX_ANILIST_ENABLED', false),
            'rate_per_minute' => 30,
            'max_pages_per_run' => 20,
            'allowed_hosts' => ['anilist.co', 's4.anilist.co'],
        ],

        'mangadex' => [
            'class' => MangaDexProvider::class,
            'enabled' => (bool) env('BOOKFLIX_MANGADEX_ENABLED', false),
            'rate_per_minute' => 30,
            'max_pages_per_run' => 20,
            'allowed_hosts' => ['mangadex.org', 'api.mangadex.org', 'uploads.mangadex.org'],
        ],

        'mangaupdates' => [
            'class' => MangaUpdatesProvider::class,
            'enabled' => (bool) env('BOOKFLIX_MANGAUPDATES_ENABLED', false),
            'rate_per_minute' => 20,
            'max_pages_per_run' => 20,
            'allowed_hosts' => ['www.mangaupdates.com', 'api.mangaupdates.com', 'cdn.mangaupdates.com'],
        ],

        'comicvine' => [
            'class' => ComicVineProvider::class,
            'api_key' => env('BOOKFLIX_COMICVINE_API_KEY'),
            'enabled' => (bool) env('BOOKFLIX_COMICVINE_ENABLED', false),
            'rate_per_minute' => 3,
            'max_pages_per_run' => 20,
            'allowed_hosts' => ['comicvine.gamespot.com'],
        ],

        'metron' => [
            'class' => MetronProvider::class,
            'username' => env('BOOKFLIX_METRON_USERNAME'),
            'password' => env('BOOKFLIX_METRON_PASSWORD'),
            'enabled' => (bool) env('BOOKFLIX_METRON_ENABLED', false),
            // One page job a minute; each makes at most 19 requests (see MetronProvider::DETAILS_PER_PAGE), under Metron's polite 20 a minute.
            'rate_per_minute' => 1,
            'max_pages_per_run' => 20,
            'allowed_hosts' => ['metron.cloud', 'static.metron.cloud'],
        ],

        'hardcover' => [
            'class' => HardcoverProvider::class,
            'api_token' => env('BOOKFLIX_HARDCOVER_API_TOKEN'),
            'enabled' => (bool) env('BOOKFLIX_HARDCOVER_ENABLED', false),
            'rate_per_minute' => 30,
            'max_pages_per_run' => 20,
            'allowed_hosts' => ['hardcover.app', 'api.hardcover.app', 'assets.hardcover.app'],
        ],

        'gutenberg' => [
            'class' => GutenbergProvider::class,
            'enabled' => (bool) env('BOOKFLIX_GUTENBERG_ENABLED', false),
            // The catalogue is one CSV read from a local copy, so a page costs no request; the rate only paces the pages.
            'rate_per_minute' => 10,
            'max_pages_per_run' => 20,
            // Rows a page job imports. One book takes about 22 queries to a database far away, so 25 books fit well inside the ingestion worker's
            // 120-second limit (config/horizon.php); 500 never did.
            'page_size' => 25,
            'allowed_hosts' => ['www.gutenberg.org', 'gutenberg.org', 'gutenberg.pglaf.org'],
            // Gutenberg's robot policy keeps automated downloads off www.gutenberg.org: book files and rights records come from the `cache/epub` tree
            // (one `<id>/` folder per book) on a mirror in its official list (www.gutenberg.org/MIRRORS.ALL). Old Dominion University's
            // `gutenberg-epub` mirror holds that tree; gutenberg.pglaf.org, also listed, sent files at about 7 KB/s on 2026-12-08.
            'epub_mirror' => 'https://mirror.cs.odu.edu/gutenberg-epub',
        ],

        'standardebooks' => [
            'class' => StandardEbooksProvider::class,
            'enabled' => (bool) env('BOOKFLIX_STANDARDEBOOKS_ENABLED', false),
            'rate_per_minute' => 6,
            'max_pages_per_run' => 20,
            'allowed_hosts' => ['standardebooks.org'],
        ],

        'wikidata' => [
            'class' => null,
            'enabled' => (bool) env('BOOKFLIX_WIKIDATA_ENABLED', false),
            'rate_per_minute' => 20,
            'max_pages_per_run' => 20,
            'allowed_hosts' => ['www.wikidata.org', 'query.wikidata.org'],
        ],

        'wikipedia' => [
            'class' => null,
            'enabled' => (bool) env('BOOKFLIX_WIKIPEDIA_ENABLED', false),
            'rate_per_minute' => 30,
            'max_pages_per_run' => 20,
            'allowed_hosts' => ['wikimedia.org', 'en.wikipedia.org'],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Signal Sources
    |--------------------------------------------------------------------------
    |
    | `bookflix:sync-signals` checks this many media per run, least recently checked first:
    | Wikidata lookups share one SPARQL query per run, each Wikipedia pageview check is one request.
    |
    */

    'signals' => [
        'wikidata_batch' => 50,
        'wikipedia_batch' => 100,
    ],

    /*
    |--------------------------------------------------------------------------
    | Sync Cursor
    |--------------------------------------------------------------------------
    |
    | A finished sync moves a provider's cursor to the moment its walk began,
    | minus this many minutes, so a record updated while the walk was running is
    | read again by the next one. Imports are idempotent, so the overlap is harmless.
    |
    */

    'sync' => [
        'cursor_overlap_minutes' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Popularity
    |--------------------------------------------------------------------------
    |
    | `bookflix:score-popularity` ranks every (source, metric) pair as a percentile
    | and averages a media's ranks with these weights. A metric not listed weighs 1.
    | The readers' own rating aggregate (the synthetic `bookflix` source) is left
    | out until Phase 6 gives it a place in the recommender.
    |
    */

    'popularity' => [
        'weights' => [
            'popularity' => 3,
            'follows' => 3,
            'pageviews_30d' => 3,
            'favourites' => 2,
            'ratings_count' => 1,
            'average_rating' => 1,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Duplicate Detection
    |--------------------------------------------------------------------------
    |
    | Title similarity (pg_trgm) at or above `auto_title_similarity` merges
    | automatically when a creator is shared and the years are within
    | `year_window`. From `review_min_similarity` up, an admin reviews the pair;
    | for review a title also matches the other side's alternative titles.
    |
    */

    'dedup' => [
        'auto_title_similarity' => 0.90,
        'review_min_similarity' => 0.75,
        'year_window' => 1,
        // Taken off a pair's score when both sides credit someone and no one is on both, never below `review_min_similarity`: the pair
        // sinks down the review queue and never auto-merges, and an admin still decides (one person is often spelled two ways).
        'creator_mismatch_penalty' => 0.2,
    ],

    /*
    |--------------------------------------------------------------------------
    | Length Buckets
    |--------------------------------------------------------------------------
    |
    | The length filter: up to `short` is short, up to `medium` is medium, more is
    | long. A media with a page count is bucketed by pages, otherwise by chapters.
    |
    */

    'length_buckets' => [
        'pages' => ['short' => 200, 'medium' => 500],
        'chapters' => ['short' => 30, 'medium' => 100],
    ],

    /*
    |--------------------------------------------------------------------------
    | Classification
    |--------------------------------------------------------------------------
    |
    | Automatic classes below `min_confidence` are dropped. The public site shows
    | accepted classes plus pending ones at or above `public_min_confidence`.
    | A media keeps one primary class and at most `max_secondary` secondary ones.
    | The Dewey classifier's confidence is capped at `classifier_max_confidence`,
    | below the public minimum, so its guesses wait for a reviewer.
    |
    */

    'classification' => [
        'public_min_confidence' => 0.80,
        'min_confidence' => 0.50,
        'max_secondary' => 3,
        'classifier_max_confidence' => 0.79,
    ],

    /*
    |--------------------------------------------------------------------------
    | Search
    |--------------------------------------------------------------------------
    |
    | The semantic leg keeps a neighbour only when its cosine similarity to the
    | query is at least `semantic_min_similarity`; to be tuned on the real model.
    | Its timeout, cache and pause after a failure are SemanticLeg's constants.
    |
    */

    'search' => [
        'semantic_min_similarity' => 0.80,
    ],

    /*
    |--------------------------------------------------------------------------
    | Interaction Weights
    |--------------------------------------------------------------------------
    |
    | How much each signal says about taste, seeded into the `interaction-weights`
    | model version (D-15). `reading_progress` is per percentage point of the
    | event's value; a rating counts (score - `rating_midpoint`) * `rating_scale`;
    | a signal loses half its weight every `half_life_days`.
    |
    */

    'interaction_weights' => [
        'view' => 1,
        'click' => 1,
        'recommendation_click' => 1.5,
        'library_add' => 3,
        'reading_start' => 4,
        'reading_progress' => 0.05,
        'reading_complete' => 8,
        'favorite' => 6,
        'rating_midpoint' => 5.5,
        'rating_scale' => 1.2,
        'review' => 4,
        'abandon' => -4,
        'search' => 0,
        'half_life_days' => 90,
    ],

    /*
    |--------------------------------------------------------------------------
    | Hybrid Weights
    |--------------------------------------------------------------------------
    |
    | How the ranker blends its normalized features, seeded into the
    | `hybrid-weights` model version. The weights besides `context` add up to 1.
    |
    */

    'hybrid_weights' => [
        'content' => 0.30,
        'collaborative' => 0.25,
        'dewey' => 0.10,
        'popularity' => 0.10,
        'freshness' => 0.05,
        'preference' => 0.15,
        'novelty' => 0.05,
        'context' => 0.0,
    ],

    /*
    |--------------------------------------------------------------------------
    | Recommendations
    |--------------------------------------------------------------------------
    |
    | `cache_minutes` is how long a reader's ranked shelves are kept,
    | `cold_start_min_interactions` how many signals a reader needs before the
    | personalized shelves replace the cold-start ones, and `epsilon` the share
    | of a shelf given to exploration. `trending_weight` is how much of
    | Bookflix's own activity (0 to 1) `Media::trending()` adds to the
    | provider popularity score (0 to 1).
    |
    */

    'recommendations' => [
        'cache_minutes' => 10,
        'cold_start_min_interactions' => 5,
        'epsilon' => 0.10,
        // Order Similar To, Popular in Your Genres and Discover Something New by Thompson sampling of their click rates once each has enough impressions.
        'bandit_enabled' => false,
        // A shelf of candidates that the shelves before it left with fewer titles than this is not shown.
        'min_shelf_size' => 4,
        'trending_weight' => 0.05,
        // How long the log of served recommendations (and its events) is kept before `model:prune` deletes it.
        'retention_days' => 90,
        // A library add counts as led to by a tile when its click was this recent.
        'library_add_window_minutes' => 30,
        // How long Home's undo toast stays; browser tests shorten it so they do not wait real seconds.
        'undo_seconds' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | AI
    |--------------------------------------------------------------------------
    |
    | An open-source model behind a hosted OpenAI-compatible Chat Completions
    | API. Nothing is sent until `enabled` is on and the base URL, key and the
    | model for the feature's tier are set. `models.fast` answers search intent
    | and explanations, `models.smart` the assistant and summaries. `json_mode`
    | is json_object, json_schema or none. `max_output_tokens` is per feature,
    | `daily_token_cap` and `weekly_token_cap` per user, and `log_payloads` writes prompts to the log
    | (never the key).
    |
    */

    'ai' => [
        'enabled' => (bool) env('BOOKFLIX_AI_ENABLED', false),
        'base_url' => env('BOOKFLIX_AI_BASE_URL'),
        'api_key' => env('BOOKFLIX_AI_API_KEY'),
        'models' => [
            'fast' => env('BOOKFLIX_AI_MODEL_FAST'),
            'smart' => env('BOOKFLIX_AI_MODEL_SMART'),
            // Reads pictures a reader attaches to the assistant; unset, image attachments are not offered (P11-R26).
            'vision' => env('BOOKFLIX_AI_MODEL_VISION'),
        ],
        'json_mode' => env('BOOKFLIX_AI_JSON_MODE', 'json_object'),
        'timeout' => 20,
        'max_output_tokens' => [
            'intent' => 300,
            'assistant' => 800,
            'summary' => 300,
            'explanation' => 80,
        ],
        // Per reader: today from midnight UTC, this week from Monday midnight UTC (the assistant's Usage page shows both).
        'daily_token_cap' => (int) env('BOOKFLIX_AI_DAILY_TOKEN_CAP', 50000),
        'weekly_token_cap' => (int) env('BOOKFLIX_AI_WEEKLY_TOKEN_CAP', 250000),
        'log_payloads' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Page descriptions
    |--------------------------------------------------------------------------
    |
    | The meta description of every page that does not build its own (Task
    | 6.1, P6-R3), by route name, plus the site's default. Story, series,
    | shelf and collection pages write theirs from what they show, and the
    | landing and legal pages carry their own. Plain
    | sentences about what the page does: no numbers and no promises.
    |
    */

    'seo' => [
        'default_description' => 'Bookflix keeps every comic, manga, novel and webcomic you read on one calm shelf, filed the way a library would.',
        'descriptions' => [
            'login' => 'Sign in to Bookflix to get back to your library, your reading and your collections.',
            'register' => 'Make a Bookflix account and keep the stories you read on one shelf, filed the way a library would.',
            'password.request' => 'Ask for a link to reset your Bookflix password.',
            'password.reset' => 'Choose a new password for your Bookflix account.',
            'password.confirm' => 'Confirm your password before you change something sensitive on your account.',
            'two-factor.login' => 'Enter the code from your authenticator app to finish signing in.',
            'verification.notice' => 'Confirm your email address to start using Bookflix.',
            'onboarding' => 'Pick a few stories and subjects you like so Bookflix can start your shelf.',
            'home' => 'Your shelf on Bookflix: what you are reading, what comes next and what is new in the library.',
            'search' => 'Search the Bookflix library by title, author, genre, theme or tag.',
            'discover' => 'Browse the Bookflix library by genre, format and mood to find your next story.',
            'explore.index' => 'Walk the Bookflix library the way a librarian files it, from broad subjects down to single shelves.',
            'library.index' => 'The stories you keep on Bookflix, with where you are in each one.',
            'library.upload' => 'Add a file you own to your Bookflix library and read it here. Only you can see it.',
            'collections.index' => 'Your collections on Bookflix: shelves of stories you put together yourself.',
            'history.index' => 'What you have read on Bookflix, most recent first.',
            'profile.show' => 'Your reading on Bookflix at a glance: what you are reading, your ratings and your reviews.',
            'assistant' => 'Ask Bookflix for a story to read next, or about a story you are reading.',
            'settings.edit' => 'Your Bookflix account, reading, privacy and security settings on one page.',
            'admin.index' => 'What needs attention across the Bookflix catalogue, reviews, operations and people.',
            'admin.media.index' => 'Every story in the Bookflix catalogue, with its sources and status.',
            'admin.media.edit' => 'Edit a story in the Bookflix catalogue.',
            'admin.content' => 'Reading files waiting to be checked, and those already offered to readers.',
            'admin.staff-picks' => 'Choose and order the staff picks readers see.',
            'admin.applications' => 'Read what creators sent through Publish on Bookflix and keep where each one stands.',
            'admin.licenses' => 'Record what creators and publishers agreed to, and add the files a licence covers.',
            'admin.duplicates' => 'Possible duplicate stories to merge or keep apart.',
            'admin.classifications' => 'Library classes waiting for review before readers see them.',
            'admin.providers' => 'Catalogue sources, their last sync and what each one brought in.',
            'admin.models' => 'The recommendation models and how each version performs.',
            'admin.models.compare' => 'Compare two versions of a recommendation model.',
            'admin.users' => 'Reader and admin accounts, their status and their recent activity.',
            'admin.moderation' => 'Reports from readers about reviews and stories, waiting for a decision.',
            'admin.settings' => 'Your admin account and its security settings.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Analytics
    |--------------------------------------------------------------------------
    |
    | Vercel Web Analytics (owner, P6-R24): page views counted without cookies,
    | by a visitor hash Vercel discards after a day. On by itself on Vercel,
    | which sets VERCEL=1 (the project's Analytics tab must be enabled too);
    | VERCEL_ANALYTICS=false turns it off. `script` is the path Vercel serves
    | it from on this site's own domain. Admin pages never load it. Before a
    | view is sent the query string is dropped and, under each `masked_paths`
    | prefix, the rest of the path (a conversation, a collection, a token) is
    | replaced by "[hidden]". The privacy page lists it while it is on.
    |
    */

    'analytics' => [
        'vercel' => (bool) env('VERCEL_ANALYTICS', env('VERCEL', false)),
        'script' => env('VERCEL_ANALYTICS_SCRIPT', '/_vercel/insights/script.js'),
        'masked_paths' => ['/assistant/', '/collections/', '/email/verify/', '/reset-password/', '/exports/'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Reading apps
    |--------------------------------------------------------------------------
    |
    | The free apps the public help page (/help/reading-apps, Task 7.6) lists,
    | in this order. Each `url` is the project's own site and nothing else
    | (tests/Feature/HelpReadingAppsTest.php holds the exact list). The text
    | is English source text, translated where it is shown.
    |
    */

    'reading_apps' => [
        ['name' => 'Readest', 'url' => 'https://readest.com', 'platforms' => 'All platforms, including the web', 'good_for' => 'All-round EPUB and PDF reading'],
        ['name' => 'Koodo Reader', 'url' => 'https://koodoreader.com', 'platforms' => 'All platforms', 'good_for' => 'Managing a personal EPUB and PDF library'],
        ['name' => 'KOReader', 'url' => 'https://koreader.rocks', 'platforms' => 'E-ink devices, Android, Linux', 'good_for' => 'Reading on e-ink devices'],
        ['name' => 'Foliate', 'url' => 'https://johnfactotum.github.io/foliate/', 'platforms' => 'Linux', 'good_for' => 'Clean EPUB reading on Linux'],
        ['name' => 'Thorium Reader', 'url' => 'https://thoriumreader.com', 'platforms' => 'Windows, macOS, Linux', 'good_for' => 'Accessible EPUB reading'],
        ['name' => 'Sumatra PDF', 'url' => 'https://sumatrapdfreader.org', 'platforms' => 'Windows', 'good_for' => 'Lightweight PDF, EPUB and CBZ reading'],
        ['name' => 'calibre', 'url' => 'https://calibre-ebook.com', 'platforms' => 'Windows, macOS, Linux', 'good_for' => 'Organizing and converting a library (ignore its download plugins)'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Harvest (Phase 8, brief F3 to F5)
    |--------------------------------------------------------------------------
    |
    | The harvester fetches public-domain and openly licensed books from vetted
    | sources into its own database (connection `harvest`) and private disk
    | (`harvest-raw`), and hands ready items to an admin's Verify click. Every
    | switch starts off: nothing runs until HARVEST_ENABLED=true AND the owner
    | has approved a source with `php artisan harvest:approve` (no other path
    | approves one). `auto_approve` never publishes an unscanned file (D2-12).
    | `service_token` guards the internal API; it is set in the environment
    | only, never in a file. `api_url` null means the admin screen reads the
    | harvest database in process; set it when the harvester runs elsewhere.
    | `breaker_threshold` failed runs in a row pause a source. The default caps
    | apply to a source whose own `max_files` / `max_bytes` are unset.
    |
    */

    'harvest' => [
        'enabled' => (bool) env('HARVEST_ENABLED', false),
        'contact_email' => env('HARVEST_CONTACT_EMAIL'),
        'service_token' => env('HARVEST_SERVICE_TOKEN'),
        'api_url' => env('HARVEST_API_URL'),
        'auto_approve' => (bool) env('HARVEST_AUTO_APPROVE', false),
        'breaker_threshold' => 5,
        'queue' => 'harvest',
        'disk' => 'harvest-raw',
        'max_file_mb' => 100,
        'default_caps' => ['files' => 50, 'bytes_mb' => 2048],
        // TODO(owner): the storage price per GB a month, once the harvest bucket is chosen; the run report says "storage price not set" until then.
        'storage_price_per_gb_month' => null,
        // A source's `adapter` column names one of these. The comics adapter is a skeleton until vetting finds an official feed (P8-R9).
        'adapters' => [
            'gutenberg' => GutenbergAdapter::class,
            'standardebooks' => StandardEbooksAdapter::class,
            'digitalcomicmuseum' => DigitalComicMuseumAdapter::class,
        ],
        // Keyed by `sources.license_policy`. A statement is blocked by a `block` match, sent to an admin by a `review` match, by no `allow` match or
        // by a jurisdiction not listed, and allowed only otherwise (LicenseGate). Non-commercial and no-derivatives licences need the owner's call,
        // so they go to review.
        'license_policies' => [
            'us_public_domain' => [
                'allow' => ['/Public domain in the USA/i', '/Public domain in the US\b/i', '/Public domain in the United States/i'],
                'review' => [],
                'block' => ['/copyrighted|all rights reserved/i'],
                'jurisdictions' => ['US'],
            ],
            'cc_by_or_public_domain' => [
                'allow' => ['/CC[ -]BY(?![ -]N)|Creative Commons Attribution|public domain/i'],
                'review' => ['/\b(NC|ND)\b|NonCommercial|Non-Commercial|NoDerivatives|No Derivatives/i'],
                'block' => ['/copyrighted|all rights reserved/i'],
                'jurisdictions' => ['US'],
            ],
        ],

        // Brief F4: never integrated, scraped, proxied, embedded or linked. A source is refused when its address, or any file host it lists, is one
        // of these domains or a subdomain of one (matched on the whole host, lowercased, trailing dot dropped), and when its name or key contains
        // one of `excluded_names` (tools and kinds of site with no domain of their own). P8-R8: the domains are best effort, since mirrors move.
        // TODO(owner): confirm current domains, and add any new mirror of these sites when one appears.
        'excluded_hosts' => [
            'annas-archive.org', 'annas-archive.li', 'annas-archive.se',
            'z-library.sk', 'z-lib.org', '1lib.sk', 'singlelogin.re',
            'libgen.is', 'libgen.rs', 'libgen.st', 'libgen.li',
            'sci-hub.se', 'sci-hub.st', 'sci-hub.ru',
            'mobilism.org', 'myanonamouse.net', 'welib.org', 'flibusta.is',
            'oceanofpdf.com', 'oceanofepub.com', 'vdoc.pub', 'pdfcoffee.com',
            'getcomics.org', 'getcomics.info', 'readcomiconline.li', 'batcave.biz',
            'audiobookbay.lu', 'nyaa.si',
            'mangafire.to', 'manganato.com', 'mangakatana.com', 'mangapill.com', 'mangahere.cc', 'fanfox.net', 'toonily.com',
            'novelfire.net', 'ranobes.net',
            // Directories of the sites above.
            'wotaku.wiki', 'theindex.moe', 'everythingmoe.com',
            // Metadata only (masterplan Global Constraints): never a source of chapter images or files.
            'mangadex.org',
        ],
        // TODO(owner): name the magazine PDF sites the brief means; until then any source whose name says "magazine pdf" is refused.
        'excluded_names' => [
            'libation', 'acsm-calibre-plugin', 'audible', 'lightnovel crawler', 'webtoepub', 'fmd2', 'comics downloader', 'hdoujindownloader',
            'calibre download plugin', 'kindle jailbreak', 'suwayomi', 'magazine pdf',
        ],
    ],

];
