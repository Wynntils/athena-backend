<?php

return [
    'general' => [
        'userAgent' => 'WynntilsAthena/2.0.0',
        'apiKey' => env('MASTER_TOKEN'),
    ],

    'capes' => [
        'token' => env('CAPE_TOKEN'),
    ],

    'crash_reports' => [
        'spike' => [
            // A combination spikes when its last 24 hours reach both the minimum and the multiplier times its baseline daily average.
            'min_occurrences' => (int) env('CRASH_SPIKE_MIN_OCCURRENCES', 10),
            'multiplier' => (float) env('CRASH_SPIKE_MULTIPLIER', 3),
            'baseline_days' => (int) env('CRASH_SPIKE_BASELINE_DAYS', 7),
            'cooldown_hours' => (int) env('CRASH_SPIKE_COOLDOWN_HOURS', 24),
        ],
    ],

    'webhook' => [
        'discord' => [
            'webhook' => [
                'log' => env('DISCORD_LOG_WEBHOOK'),
                'capes' => env('DISCORD_CAPE_WEBHOOK'),
                'crash' => env('DISCORD_CRASH_WEBHOOK'),
            ],
            'username' => env('DISCORD_USERNAME', 'Athena'),
            'avatar' => env('DISCORD_AVATAR', 'https://cdn.wynntils.com/athena_logo_1600x1600.png'),
        ],
    ],

    'api' => [
        'wynnpool' => [
            'itemWeights' => 'https://api.wynnpool.com/item/weight/all',
        ],
        'nori' => [
            'itemWeights' => 'https://nori.fish/api/item/mythic',
        ],
        'wynn' => [
            'apiKey' => env('WYNN_APIKEY'),

            'mapLabels' => 'https://raw.githubusercontent.com/Wynntils/Data-Storage/master/map-labels.json',
            'npcLocations' => 'https://raw.githubusercontent.com/Wynntils/Data-Storage/master/npc-locations.json',
            'builderIds' => 'https://wynnbuilder.github.io/compress.json',

            'v2' => [
                'ingredients' => 'https://api.wynncraft.com/v2/ingredient/search/skills/%5Etailoring,armouring,jeweling,cooking,woodworking,weaponsmithing,alchemism,scribing',
            ],

            'v3' => [
                'leaderboards' => 'https://api.wynncraft.com/v3/leaderboards/',
                'territories' => 'https://api.wynncraft.com/v3/guild/list/territory',
                'mapLocations' => 'https://api.wynncraft.com/v3/map/locations',
                'items' => 'https://api.wynncraft.com/v3/item/database?fullResult=True',
                'guildInfo' => 'https://api.wynncraft.com/v3/guild/',
                'onlinePlayers' => 'https://api.wynncraft.com/v3/player',
                'worldEvents' => 'https://api.wynncraft.com/v3/map/world-events',
                'lootPools' => 'https://api.wynncraft.com/v3/map/loot-pools',
            ],
        ],

        'mojang' => [
            'auth' => env('MOJANG_AUTH_SERVER',
                'https://sessionserver.mojang.com/session/minecraft/hasJoined?username=%s&serverId=%s'),
        ],
    ],
];
