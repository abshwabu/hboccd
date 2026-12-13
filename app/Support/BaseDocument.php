<?php

namespace App\Support;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use App\Support\Concerns\PostableDocument;
use App\Support\Concerns\SupportsDowntimeEntry;
use Illuminate\Database\Eloquent\Model;

/**
 * Base Eloquent model for branch-scoped, auditable, postable ERP documents.
 */
abstract class BaseDocument extends Model
{
    use Auditable;
    use BelongsToBranch;
    use PostableDocument;
    use SupportsDowntimeEntry;
}
