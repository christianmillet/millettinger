<?php

namespace App\Enums;

use App\Support\Milestones;

/**
 * What kind of moment it is. Milestones are someone's news, so only their
 * owner may post them ({@see Milestones}).
 */
enum MomentKind: string
{
    case Everyday = 'everyday';
    case Performance = 'performance';
    case Trip = 'trip';
    case Celebration = 'celebration';
    case Engagement = 'engagement';
    case Wedding = 'wedding';
    case Birth = 'birth';
    case Graduation = 'graduation';
    case NewJob = 'new_job';
    case NewPet = 'new_pet';
    case NewHome = 'new_home';
    case Passing = 'passing';
    case Tradition = 'tradition';

    public function label(): string
    {
        return match ($this) {
            self::Everyday => 'Just because',
            self::Performance => 'Performance',
            self::Trip => 'Trip',
            self::Celebration => 'Celebration',
            self::Engagement => 'Engagement',
            self::Wedding => 'Wedding',
            self::Birth => 'Birth',
            self::Graduation => 'Graduation',
            self::NewJob => 'New job',
            self::NewPet => 'New pet',
            self::NewHome => 'New home',
            self::Passing => 'Passing',
            self::Tradition => 'Tradition',
        };
    }

    public function isMilestone(): bool
    {
        return ! in_array($this, [self::Everyday, self::Performance, self::Trip, self::Celebration], true);
    }

    /** @return list<array{value: string, label: string, milestone: bool}> */
    public static function options(): array
    {
        return array_map(fn (self $k) => ['value' => $k->value, 'label' => $k->label(), 'milestone' => $k->isMilestone()], self::cases());
    }
}
