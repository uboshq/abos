<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services\Connect;

use RuntimeException;

/** শিট টানা গেল না — কারণটা মানুষের ভাষায়, সংযোগের অবস্থায় দেখানোর জন্য ([[GoogleSheet::sync()]]) */
final class SheetProblem extends RuntimeException {}
