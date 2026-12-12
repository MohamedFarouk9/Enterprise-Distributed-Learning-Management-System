<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Enums;

enum RoleSlug: string
{
    case Student = 'student';
    case Instructor = 'instructor';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Student => 'Student',
            self::Instructor => 'Instructor',
            self::Admin => 'Administrator',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Student => 'Learners who browse the catalog and enroll in courses.',
            self::Instructor => 'Educators who author courses in addition to student learning capabilities.',
            self::Admin => 'Platform administrators with full governance, RBAC, and kill-switch control.',
        };
    }

    /**
     * @return list<PermissionSlug>
     */
    public function defaultPermissions(): array
    {
        return match ($this) {
            self::Student => [
                PermissionSlug::CatalogCoursesBrowse,
                PermissionSlug::LearningCoursesEnroll,
            ],
            self::Instructor => [
                PermissionSlug::CatalogCoursesBrowse,
                PermissionSlug::LearningCoursesEnroll,
                PermissionSlug::AuthoringCoursesManage,
            ],
            self::Admin => PermissionSlug::cases(),
        };
    }
}
