<?php

namespace App\Modules\Warehouse\DTOs;

final class StockStatus
{
    public const string AVAILABLE = 'available';

    public const string RESERVED = 'reserved';

    public const string IN_TRANSIT = 'in_transit';

    public const string QUARANTINE = 'quarantine';

    public const string WRITTEN_OFF = 'written_off';

    /** @var list<string> */
    public const array ALL = [
        self::AVAILABLE,
        self::RESERVED,
        self::IN_TRANSIT,
        self::QUARANTINE,
        self::WRITTEN_OFF,
    ];
}
