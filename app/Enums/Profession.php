<?php

namespace App\Enums;

enum Profession: string
{
    case Kuafor = 'kuafor';
    case Berber = 'berber';
    case Guzellik = 'guzellik';
    case Diyetisyen = 'diyetisyen';
    case Psikolog = 'psikolog';
    case Fizyoterapist = 'fizyoterapist';
    case Koc = 'koc';
    case Danisman = 'danisman';
    case Freelancer = 'freelancer';
    case Diger = 'diger';

    public function group(): ProfessionGroup
    {
        return match ($this) {
            self::Kuafor, self::Berber, self::Guzellik => ProfessionGroup::Salon,
            self::Diyetisyen, self::Psikolog, self::Fizyoterapist, self::Koc, self::Danisman => ProfessionGroup::Consulting,
            self::Freelancer, self::Diger => ProfessionGroup::Freelance,
        };
    }
}
