<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class CirculationAccess
{
    public static function staff(User $actor): void
    {
        if (!self::isStaff($actor)) {
            throw new AccessDeniedException();
        }
    }

    public static function admin(User $actor): void
    {
        if (!in_array('ROLE_ADMIN', $actor->getRoles(), true)) {
            throw new AccessDeniedException();
        }
    }

    public static function memberOrStaff(User $actor, int $memberId): void
    {
        if (!self::isStaff($actor) && ($actor->getId() !== $memberId || !in_array('ROLE_ADHERENT', $actor->getRoles(), true))) {
            throw new AccessDeniedException();
        }
    }

    private static function isStaff(User $actor): bool
    {
        return array_intersect($actor->getRoles(), ['ROLE_ADMIN', 'ROLE_BIBLIOTHECAIRE']) !== [];
    }
}
