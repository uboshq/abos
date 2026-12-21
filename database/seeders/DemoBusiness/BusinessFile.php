<?php

declare(strict_types=1);

namespace Database\Seeders\DemoBusiness;

use InvalidArgumentException;

/**
 * One demo business, read from database/demo/<kind>.php (Managio demo, CO 20 Dec 2026: a business per kind of shop).
 *
 * The file returns one array - see database/demo/_template.php for every key with an example. In short:
 *   kind, company (code DEMO..., names, address, phone), branches (2-3, the first is the main one), user (login),
 *   categories, brands, products (code, names, category, brand, unit, purchase/sale/wholesale price, optional mrp,
 *   batch/expiry, serials for IMEI or serial-tracked goods, opening qty per branch), customers, suppliers, employees,
 *   opening (cash), and story: the dated business days (purchase, sale, collect, pay, expense, return, close_day).
 *
 * Rules the loader enforces, so a data file can never reach a real business or a real person:
 *   - the company code starts with DEMO;
 *   - every phone number starts with 010 (no such operator in Bangladesh - no SMS can reach anyone);
 *   - every email ends with @demo.invalid;
 *   - codes are unique inside their list, and every code a row points to (category, brand, branch, product, party) exists.
 * Problems are collected and reported together (one run shows every mistake in the file, not the first).
 */
final class BusinessFile
{
    public const ACTIONS = ['purchase', 'sale', 'collect', 'pay', 'expense', 'return', 'close_day', 'po', 'order', 'do'];

    /** how far an 'order' row goes - the sales order, its challan, or the bill (the default) */
    public const ORDER_UNTIL = ['order', 'challan', 'bill'];

    /** Expense heads a story row may name, and their chart codes; a row may also give a chart code (52xx) itself. */
    public const EXPENSE_HEADS = [
        'salary' => '5201', 'rent' => '5202', 'electricity' => '5203', 'utilities' => '5203', 'mobile' => '5205', 'internet' => '5205',
        'repair' => '5206', 'office' => '5207', 'misc' => '5207', 'entertainment' => '5208', 'marketing' => '5209', 'fuel' => '5216',
        'transport' => '5217', 'loading' => '5218', 'labour' => '5220', 'insurance' => '5221',
        // the shop words the kinds' files use, on the nearest standard head
        'service_charge' => '5202', 'cleaning' => '5206', 'packaging' => '5207', 'tea' => '5208', 'delivery' => '5217',
    ];

    /** @param array<string, mixed> $data */
    private function __construct(public readonly string $kind, private readonly array $data) {}

    public static function directory(): string
    {
        return base_path('database/demo');
    }

    /** @return list<string> every kind with a data file (files starting with _ are templates, not businesses) */
    public static function kinds(): array
    {
        $kinds = [];
        foreach (glob(self::directory().'/*.php') ?: [] as $path) {
            $name = basename($path, '.php');
            if (! str_starts_with($name, '_')) {
                $kinds[] = $name;
            }
        }
        sort($kinds);

        return $kinds;
    }

    public static function load(string $kind): self
    {
        if (preg_match('/^[a-z][a-z0-9_]*$/', $kind) !== 1) {
            throw new InvalidArgumentException('A kind is lower-case letters, digits and _: '.$kind);
        }
        $path = self::directory().'/'.$kind.'.php';
        if (! is_file($path)) {
            throw new InvalidArgumentException('No data file for '.$kind.' - expected '.$path);
        }
        $data = require $path;
        if (! is_array($data)) {
            throw new InvalidArgumentException($path.' must return an array');
        }
        $file = new self($kind, $data);
        $problems = $file->problems();
        if ($problems !== []) {
            throw new InvalidArgumentException("The data file for {$kind} has ".count($problems)." problem(s):\n - ".implode("\n - ", $problems));
        }

        return $file;
    }

    /** @return list<string> */
    public function problems(): array
    {
        $p = [];
        $d = $this->data;
        if (($d['kind'] ?? null) !== $this->kind) {
            $p[] = "kind must be '{$this->kind}' (the file name)";
        }
        $code = (string) ($d['company']['code'] ?? '');
        if (! str_starts_with(strtoupper($code), 'DEMO')) {
            $p[] = "company.code must start with DEMO (is '{$code}')";
        }
        foreach (['name_en', 'name_bn', 'address_en', 'phone'] as $key) {
            if (blank($d['company'][$key] ?? null)) {
                $p[] = "company.{$key} is missing";
            }
        }
        if (blank($d['user']['login'] ?? null)) {
            $p[] = 'user.login is missing';
        }
        if (count($this->branches()) < 1) {
            $p[] = 'branches: at least one';
        }

        // every phone 010..., every email @demo.invalid - anywhere in the file
        array_walk_recursive($d, function (mixed $value, int|string $key) use (&$p): void {
            if (! is_string($value) || ! is_string($key)) {
                return;
            }
            if (in_array($key, ['phone', 'mobile', 'contact_phone', 'emergency_mobile'], true) && $value !== '' && ! str_starts_with($value, '010')) {
                $p[] = "{$key} {$value} does not start with 010";
            }
            if ($key === 'email' && $value !== '' && ! str_ends_with($value, '@demo.invalid')) {
                $p[] = "email {$value} does not end with @demo.invalid";
            }
        });

        foreach (['branches', 'categories', 'brands', 'products', 'customers', 'suppliers', 'employees'] as $list) {
            $codes = array_column($this->list($list), 'code');
            foreach (array_diff_assoc($codes, array_unique($codes)) as $twice) {
                $p[] = "{$list}: code {$twice} appears twice";
            }
            foreach ($this->list($list) as $i => $row) {
                if (blank($row['code'] ?? null)) {
                    $p[] = "{$list}[{$i}] has no code";
                }
            }
        }

        $branches = array_column($this->branches(), 'code');
        $products = array_column($this->products(), 'code');
        foreach ($this->products() as $row) {
            foreach (['category' => 'categories', 'brand' => 'brands'] as $field => $list) {
                if (filled($row[$field] ?? null) && ! in_array($row[$field], array_column($this->list($list), 'code'), true)) {
                    $p[] = "product {$row['code']}: {$field} {$row[$field]} is not in {$list}";
                }
            }
            foreach (['purchase_price', 'sale_price'] as $price) {
                // a service may cost the shop nothing to buy in (no stock), but it is never sold for nothing
                $floorOk = $price === 'purchase_price' && $this->isService($row) ? 0 : 1;
                if (! is_numeric($row[$price] ?? null) || bccomp((string) $row[$price], '0', 4) < $floorOk) {
                    $p[] = "product {$row['code']}: {$price} must be above 0".($floorOk === 0 ? ' (0 for a service)' : '');
                }
            }
            foreach (array_keys((array) ($row['opening'] ?? [])) as $branch) {
                if (! in_array($branch, $branches, true)) {
                    $p[] = "product {$row['code']}: opening branch {$branch} is not in branches";
                }
            }
            $byBranch = $this->serialsByBranch($row);
            $all = array_merge([], ...array_values($byBranch));
            if (count($all) !== count(array_unique($all))) {
                $p[] = "product {$row['code']}: a serial appears twice";
            }
            foreach ($byBranch as $branch => $pieces) {
                if (! in_array($branch, $branches, true)) {
                    $p[] = "product {$row['code']}: serials of branch {$branch}, which is not in branches";
                }
            }
            if ($this->isSerial($row)) {
                foreach ((array) ($row['opening'] ?? []) as $branch => $qty) {
                    if ((int) $qty > count($byBranch[$branch] ?? [])) {
                        $p[] = "product {$row['code']}: opening qty {$qty} in {$branch} is more than the serials listed for it";
                    }
                }
            }
            if (($row['serial_kind'] ?? 'imei') === 'imei') {
                foreach ($all as $imei) {
                    if (! \App\Modules\Inventory\Support\Imei::valid((string) $imei)) {
                        $p[] = "product {$row['code']}: {$imei} is not a valid IMEI (15 digits, check digit)";
                    }
                }
            }
            if ($this->isService($row) && ((array) ($row['opening'] ?? []) !== [] || $all !== [] || ! empty($row['batch']))) {
                $p[] = "product {$row['code']}: a service has no opening stock, serials or lots";
            }
        }

        foreach ($this->customers() as $row) {
            if (filled($row['type'] ?? null) && ! is_string($row['type'])) {
                $p[] = "customer {$row['code']}: type is a party type code";
            }
        }

        foreach ((array) ($d['extras'] ?? []) as $class) {
            if (! is_string($class) || ! class_exists($class) || ! is_subclass_of($class, Steps\DemoStep::class)) {
                $p[] = 'extras: '.json_encode($class).' is not a DemoStep class';
            }
        }

        $closed = [];
        foreach ($this->story() as $i => $step) {
            if (($step['do'] ?? null) === 'close_day') {
                $key = ($step['day'] ?? '?').'|'.($step['branch'] ?? $branches[0] ?? '');
                if (isset($closed[$key])) {
                    $p[] = "story[{$i}]: the day is already closed in story[{$closed[$key]}]";
                }
                $closed[$key] = $i;
            }
        }

        $customers = array_column($this->customers(), 'code');
        $suppliers = array_column($this->suppliers(), 'code');
        $ownCustomer = array_column($this->customers(), 'branch', 'code');
        $ownSupplier = array_column($this->suppliers(), 'branch', 'code');
        foreach ($this->story() as $i => $step) {
            $at = "story[{$i}]";
            $do = $step['do'] ?? null;
            if (! in_array($do, self::ACTIONS, true)) {
                $p[] = "{$at}: do must be one of ".implode(', ', self::ACTIONS);

                continue;
            }
            if (! is_int($step['day'] ?? null) || $step['day'] > 0 || $step['day'] < -60) {
                $p[] = "{$at}: day is a whole number from -60 (60 days ago) to 0 (today)";
            }
            if (filled($step['branch'] ?? null) && ! in_array($step['branch'], $branches, true)) {
                $p[] = "{$at}: branch {$step['branch']} is not in branches";
            }
            if (filled($step['customer'] ?? null) && ! in_array($step['customer'], $customers, true)) {
                $p[] = "{$at}: customer {$step['customer']} is not in customers";
            }
            if (filled($step['supplier'] ?? null) && ! in_array($step['supplier'], $suppliers, true)) {
                $p[] = "{$at}: supplier {$step['supplier']} is not in suppliers";
            }
            // a party with its own branch does business only there - the books refuse its papers in another branch
            $here = $step['branch'] ?? ($branches[0] ?? null);
            foreach (['customer' => $ownCustomer, 'supplier' => $ownSupplier] as $side => $own) {
                $who = $step[$side] ?? null;
                if (filled($who) && filled($own[$who] ?? null) && $own[$who] !== $here) {
                    $p[] = "{$at}: {$side} {$who} belongs to branch {$own[$who]}, but this row is in {$here} - drop the {$side}'s branch (company-wide) or move the row";
                }
            }
            if (in_array($do, ['purchase', 'pay', 'po'], true) && blank($step['supplier'] ?? null)) {
                $p[] = "{$at}: {$do} needs a supplier";
            }
            if (in_array($do, ['collect', 'order', 'do'], true) && blank($step['customer'] ?? null)) {
                $p[] = "{$at}: {$do} needs a customer";
            }
            if ($do === 'order' && ! in_array($step['until'] ?? 'bill', self::ORDER_UNTIL, true)) {
                $p[] = "{$at}: until must be one of ".implode(', ', self::ORDER_UNTIL);
            }
            foreach ((array) ($step['lines'] ?? []) as $n => $line) {
                if (! in_array($line[0] ?? null, $products, true)) {
                    $p[] = "{$at}: product ".json_encode($line[0] ?? null).' is not in products';

                    continue;
                }
                if (! is_numeric($line[1] ?? null) || bccomp((string) $line[1], '0', 4) <= 0) {
                    $p[] = "{$at}: line {$n} needs a qty above 0";
                }
                $pieces = (array) ($line[3] ?? []);
                if ($pieces !== [] && count($pieces) !== (int) $line[1]) {
                    $p[] = "{$at}: line {$n} names ".count($pieces).' pieces for a qty of '.$line[1];
                }
                if ($do === 'sale' && ! empty($this->product((string) $line[0])['rx_required']) && blank($step['rx']['doctor'] ?? null)) {
                    $p[] = "{$at}: line {$n} sells a prescription medicine - the row needs 'rx' => ['doctor' => ..., 'patient' => ...], as the counter asks";
                }
                if (in_array($do, ['sale', 'return', 'order', 'do'], true) && ($line[2] ?? null) !== null) {
                    $p[] = "{$at}: line {$n} names its own rate - a sale is at the product's price (retail, or wholesale with 'price' => 'wholesale'); leave the 3rd element null";
                }
                if (in_array($do, ['po', 'order', 'do'], true) && $this->isSerial($this->product((string) $line[0]))) {
                    $p[] = "{$at}: line {$n} is serial goods - a {$do} row names no pieces; buy or sell them on a purchase or sale row";
                }
                if ($do === 'purchase' && $this->isSerial($this->product((string) $line[0])) && $pieces === []) {
                    $p[] = "{$at}: line {$n} buys serial goods - name the new pieces as the 4th element";
                }
            }
            if (in_array($do, ['purchase', 'sale', 'return', 'po', 'order', 'do'], true) && (array) ($step['lines'] ?? []) === []) {
                $p[] = "{$at}: {$do} needs lines";
            }
            if ($do === 'return' && (! is_int($step['of'] ?? null) || ($this->story()[$step['of']]['do'] ?? null) !== 'sale' || $step['of'] >= $i)) {
                $p[] = "{$at}: return needs 'of' = the index of an earlier sale in story";
            }
            if ($do === 'expense' && ! isset(self::EXPENSE_HEADS[$step['head'] ?? '']) && preg_match('/^52\d\d$/', (string) ($step['head'] ?? '')) !== 1) {
                $p[] = "{$at}: expense head must be one of ".implode(', ', array_keys(self::EXPENSE_HEADS)).' or a 52xx chart code';
            }
            if (in_array($do, ['collect', 'pay', 'expense'], true) && (! is_numeric($step['amount'] ?? null) || bccomp((string) $step['amount'], '0', 2) <= 0)) {
                $p[] = "{$at}: {$do} needs an amount above 0";
            }
        }

        return $p;
    }

    /** @return array<string, mixed> */
    public function company(): array
    {
        return (array) $this->data['company'];
    }

    /** @return array<string, mixed> */
    public function user(): array
    {
        return (array) $this->data['user'];
    }

    /** @return list<array<string, mixed>> */
    public function branches(): array
    {
        return $this->list('branches');
    }

    /** @return list<array<string, mixed>> */
    public function products(): array
    {
        return $this->list('products');
    }

    /** @return list<array<string, mixed>> */
    public function customers(): array
    {
        return $this->list('customers');
    }

    /** @return list<array<string, mixed>> */
    public function suppliers(): array
    {
        return $this->list('suppliers');
    }

    /** @return list<array<string, mixed>> */
    public function employees(): array
    {
        return $this->list('employees');
    }

    /** @return list<array<string, mixed>> */
    public function story(): array
    {
        return array_values((array) ($this->data['story'] ?? []));
    }

    /** @return array<string, mixed> */
    public function opening(): array
    {
        return (array) ($this->data['opening'] ?? []);
    }

    /** @return array<string, mixed> one product row by its code */
    public function product(string $code): array
    {
        foreach ($this->products() as $row) {
            if (($row['code'] ?? null) === $code) {
                return $row;
            }
        }

        return [];
    }

    /** @param array<string, mixed> $row */
    public function isSerial(array $row): bool
    {
        return $this->serialsByBranch($row) !== [] || filled($row['serial_kind'] ?? null);
    }

    /** @param array<string, mixed> $row */
    public function isService(array $row): bool
    {
        return (bool) ($row['service'] ?? $row['is_service'] ?? false);
    }

    /**
     * The opening pieces of a serial product, per branch. A flat list belongs to the main (first) branch;
     * ['MIR' => [...], 'UTR' => [...]] names each branch's own pieces.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, list<string>>
     */
    public function serialsByBranch(array $row): array
    {
        $serials = (array) ($row['serials'] ?? []);
        if ($serials === []) {
            return [];
        }
        if (array_is_list($serials)) {
            return [(string) ($this->branches()[0]['code'] ?? '') => array_map('strval', $serials)];
        }

        return array_map(fn ($list) => array_map('strval', (array) $list), $serials);
    }

    /** @return list<class-string<Steps\DemoStep>> the kind's own steps, run after the common ones */
    public function extras(): array
    {
        return array_values((array) ($this->data['extras'] ?? []));
    }

    /** @return list<array<string, mixed>> */
    public function list(string $name): array
    {
        return array_values((array) ($this->data[$name] ?? []));
    }

    /** The day the books open: the day before the first story day (so every story row is dated inside an open book). */
    public function openingDay(): \Carbon\CarbonImmutable
    {
        $first = min(array_merge([0], array_map(fn (array $s) => (int) ($s['day'] ?? 0), $this->story())));

        return \Carbon\CarbonImmutable::today()->addDays($first - 1);
    }
}
