<?php
declare(strict_types=1);

namespace Tds\Ext\Ai\Support;

use Tds\Frontend\Contract\UserContext;

/**
 * What a personal API token may do. Exactly the panel permissions of the
 * journal and the shop; nothing else is grantable.
 *
 * Writing through a token is narrower than the permission suggests: the tools
 * only ever create and edit drafts (see {@see ContentTools}).
 */
final class Scopes
{
    /** Scope => label in the panel. */
    public const ALL = [
        'blog:read' => 'Ratgeber lesen',
        'blog:write' => 'Ratgeber-Entwürfe anlegen und bearbeiten',
        'shop:read' => 'Shop lesen',
        'shop:write' => 'Shop-Entwürfe anlegen und bearbeiten',
    ];

    /**
     * The scopes a user may put on a new token: known, requested, and held by
     * the user. Writing needs reading (the tools read before they write), so a
     * write scope brings its read scope along.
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
            $wanted[$scope] = true;
            if (str_ends_with($scope, ':write')) {
                $wanted[substr($scope, 0, -6) . ':read'] = true;
            }
        }

        $granted = [];
        foreach (array_keys(self::ALL) as $scope) {
            if (isset($wanted[$scope]) && $user->has($scope)) {
                $granted[] = $scope;
            }
        }
        return $granted;
    }
}
