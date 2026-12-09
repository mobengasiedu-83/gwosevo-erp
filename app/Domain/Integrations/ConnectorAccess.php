<?php

namespace App\Domain\Integrations;

use App\Models\User;

/**
 * Single source of truth for connector category names and permissions.
 *
 * The connector settings screen and the connector insight dashboards expose the same
 * organization data, so both resolve which category a user may read or change here instead of
 * re-deriving the permission rules and drifting apart.
 */
final class ConnectorAccess
{
    public const CATEGORIES = [
        'lead_capture' => 'Lead Capture',
        'crm_import' => 'CRM Import',
        'analytics' => 'Analytics & Reporting',
        'seo_insights' => 'SEO & Web Performance',
        'advertising' => 'Advertising',
        'social_analytics' => 'Social & Media Analytics',
        'platform_api' => 'Platform & API',
    ];

    /**
     * Resolve view/manage access per category for one user.
     *
     * A user holding a category grant only sees the categories they were granted. Users without any
     * category grant keep the legacy behaviour: a global integration grant reads every category, and
     * the social/token granting abilities still cover lead capture and platform API.
     *
     * @return array<string, array{view: bool, manage: bool}>
     */
    public static function map(User $user): array
    {
        $categoryPermissionNames = self::permissionNames();
        $hasCategoryGrants = $user->canAny($categoryPermissionNames);
        $globalView = $user->canAny(['integrations.view', 'integrations.manage']);
        $globalManage = $user->can('integrations.manage');

        $access = [];
        foreach (array_keys(self::CATEGORIES) as $category) {
            $manage = $user->isSuperAdmin()
                || $globalManage
                || $user->can("integrations.category.{$category}.manage")
                || (! $hasCategoryGrants && $category === 'lead_capture' && $user->can('social.settings.manage'));
            $legacyCategoryView = ! $hasCategoryGrants && (
                $globalView
                || ($category === 'lead_capture' && $user->can('social.settings.manage'))
                || ($category === 'platform_api' && $user->canAny(['integrations.tokens.manage', 'integrations.health.check']))
            );
            $access[$category] = [
                'view' => $manage
                    || $user->can("integrations.category.{$category}.view")
                    || $legacyCategoryView,
                'manage' => $manage,
            ];
        }

        return $access;
    }

    public static function canView(User $user, string $category): bool
    {
        return self::map($user)[$category]['view'] ?? false;
    }

    public static function canManage(User $user, string $category): bool
    {
        return self::map($user)[$category]['manage'] ?? false;
    }

    /**
     * Category keys this user can read, in catalog order.
     *
     * @param  array<string, string>  $categories
     * @return list<string>
     */
    public static function viewable(User $user, array $categories): array
    {
        $access = self::map($user);

        return array_values(array_filter(
            array_keys($categories),
            fn (string $category) => $access[$category]['view'] ?? false
        ));
    }

    /**
     * Category keys this user can change credentials or run checks for, in catalog order.
     *
     * @param  array<string, string>  $categories
     * @return list<string>
     */
    public static function manageable(User $user, array $categories): array
    {
        $access = self::map($user);

        return array_values(array_filter(
            array_keys($categories),
            fn (string $category) => $access[$category]['manage'] ?? false
        ));
    }

    /** @return list<string> */
    private static function permissionNames(): array
    {
        return collect(array_keys(self::CATEGORIES))
            ->flatMap(fn (string $category) => [
                "integrations.category.{$category}.view",
                "integrations.category.{$category}.manage",
            ])
            ->all();
    }
}
