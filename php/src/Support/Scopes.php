<?php
declare(strict_types=1);

namespace Tds\Ext\Ai\Support;

use Tds\Frontend\Contract\UserContext;

/**
 * What a personal API token may do: the panel permissions of the journal and
 * the shop, plus one scope per area for changing live content.
 *
 * `*:write` through a token is narrower than the permission suggests: the
 * draft tools only create and edit drafts. Changing published content needs
 * `*:edit-published`, which exists only on tokens and is never ticked by
 * default (see {@see ContentTools}).
 */
final class Scopes
{
    /** Scope => label in the panel. */
    public const ALL = [
        'blog:read' => 'Ratgeber lesen',
        'blog:write' => 'Ratgeber-Entwürfe anlegen und bearbeiten',
        'blog:edit-published' => 'Veröffentlichte Ratgeber-Artikel überarbeiten (sofort live)',
        'shop:read' => 'Shop lesen',
        'shop:write' => 'Shop-Entwürfe anlegen und bearbeiten',
        'shop:edit-published' => 'Freigegebene Shop-Produkte überarbeiten (sofort live)',
    ];

    /**
     * The scopes a scope brings along, itself first. The tools read before
     * they write and write through the panel routes, so editing live content
     * needs `write` and `write` needs `read`.
     *
     * @return list<string>
     */
    public static function implied(string $scope): array
    {
        [$area, $action] = explode(':', $scope, 2) + [1 => ''];
        return match ($action) {
            'edit-published' => [$scope, "{$area}:write", "{$area}:read"],
            'write' => [$scope, "{$area}:read"],
            default => [$scope],
        };
    }

    /**
     * The panel permission the issuer must hold for a scope. Editing live
     * content is what `*:write` already allows in the panel.
     */
    public static function requiredPermission(string $scope): string
    {
        return str_ends_with($scope, ':edit-published') ? substr($scope, 0, -strlen('edit-published')) . 'write' : $scope;
    }

    /**
     * The scopes a user may put on a new token: known, requested (with what
     * they imply), and backed by a permission the user holds.
     *
     * @param  list<mixed> $requested
     * @return list<string>
     */
    public static function grant(array $requested, UserContext $user): array
    {
        $wanted = [];
        foreach ($requested as $scope) {
            if (!is_string($scope) || !array_key_exists($scope, self::ALL)) {
                continue;
            }
            foreach (self::implied($scope) as $implied) {
                $wanted[$implied] = true;
            }
        }

        $granted = [];
        foreach (array_keys(self::ALL) as $scope) {
            if (isset($wanted[$scope]) && $user->has(self::requiredPermission($scope))) {
                $granted[] = $scope;
            }
        }
        return $granted;
    }
}
