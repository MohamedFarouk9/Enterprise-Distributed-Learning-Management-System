<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Enums;

enum PermissionSlug: string
{
    case IdentityUsersView = 'identity.users.view';
    case IdentityUsersSuspend = 'identity.users.suspend';
    case IdentityRolesView = 'identity.roles.view';
    case IdentityRolesAssign = 'identity.roles.assign';
    case GovernanceFlagsView = 'governance.flags.view';
    case GovernanceFlagsToggle = 'governance.flags.toggle';
    case CatalogCoursesBrowse = 'catalog.courses.browse';
    case LearningCoursesEnroll = 'learning.courses.enroll';
    case AuthoringCoursesManage = 'authoring.courses.manage';

    public function label(): string
    {
        return match ($this) {
            self::IdentityUsersView => 'View users',
            self::IdentityUsersSuspend => 'Suspend or activate users',
            self::IdentityRolesView => 'View roles and permissions',
            self::IdentityRolesAssign => 'Assign roles to users',
            self::GovernanceFlagsView => 'View feature flags',
            self::GovernanceFlagsToggle => 'Toggle feature flags and AI kill-switch',
            self::CatalogCoursesBrowse => 'Browse course catalog',
            self::LearningCoursesEnroll => 'Enroll in courses',
            self::AuthoringCoursesManage => 'Create and manage authored courses',
        };
    }

    public function module(): string
    {
        return explode('.', $this->value, 2)[0];
    }
}
