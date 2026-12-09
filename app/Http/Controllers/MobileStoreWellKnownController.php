<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * Serves exact JSON association files over HTTPS without redirects for:
 * - Apple iOS Universal Links: `/.well-known/apple-app-site-association`
 * - Google Android App Links:  `/.well-known/assetlinks.json`
 */
class MobileStoreWellKnownController extends Controller
{
    public function appleAppSiteAssociation(): JsonResponse
    {
        $teamId = trim((string) config('services.mobile.apple_team_id', ''));
        $appId  = $teamId !== '' ? "{$teamId}.me.thiqa.app" : 'TEAM_ID_PENDING.me.thiqa.app';

        return response()
            ->json([
                'applinks' => [
                    'details' => [
                        [
                            'appIDs'     => [$appId],
                            'components' => [
                                ['/' => '/p-pay/*'],
                                ['/' => '/card/*'],
                                ['/' => '/verify'],
                                ['/' => '/verify/*'],
                                ['/' => '/p-sign/*'],
                                ['/' => '/sign/*'],
                                ['/' => '/provider/reset-password/*'],
                            ],
                        ],
                    ],
                ],
                'webcredentials' => [
                    'apps' => [$appId],
                ],
            ], 200, [
                'Content-Type'  => 'application/json',
                'Cache-Control' => 'public, max-age=3600',
            ]);
    }

    public function androidAssetLinks(): JsonResponse
    {
        $raw          = trim((string) config('services.mobile.android_app_link_sha256', ''));
        $fingerprints = array_values(array_filter(array_map('trim', explode(',', $raw))));

        return response()
            ->json([
                [
                    'relation' => ['delegate_permission/common.handle_all_urls'],
                    'target'   => [
                        'namespace'                => 'android_app',
                        'package_name'             => 'me.thiqa.app',
                        'sha256_cert_fingerprints' => $fingerprints,
                    ],
                ],
            ], 200, [
                'Content-Type'  => 'application/json',
                'Cache-Control' => 'public, max-age=3600',
            ]);
    }
}
