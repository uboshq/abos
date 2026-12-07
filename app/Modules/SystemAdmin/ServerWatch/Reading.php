<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch;

/**
 * ⭐ One thing the server watch read — the server dashboard (owner, 7 Dec 2026; facts in docs/server-facts-7-dec.md).
 *
 * ⛔ A number the host cannot give is never guessed: it comes back as [[unavailable()]] with a reason key
 *   (`system_admin::server.reason.<key>`) and the screen says "এই সার্ভার এটা দেয় না" with that reason.
 *
 * `subject` names which disk, database, domain or file — '' when the key is one thing per host.
 * `detail` carries what a sentence on screen needs (limit, scope, file time) — never a customer's text.
 */
final class Reading
{
    public const OK = 'ok';

    public const WARN = 'warn';

    public const BAD = 'bad';

    public const INFO = 'info';

    public const UNAVAILABLE = 'unavailable';

    /**
     * @param  array<string, mixed>  $detail
     */
    private function __construct(
        public readonly string $key,
        public readonly string $subject,
        public readonly ?float $value,
        public readonly ?string $unit,
        public readonly string $state,
        public readonly ?string $reason,
        public readonly array $detail,
    ) {}

    /**
     * A measured number. Its state is decided later by [[Thresholds]] — the reader only measures.
     *
     * @param  array<string, mixed>  $detail
     */
    public static function measured(string $key, float $value, ?string $unit = null, string $subject = '', array $detail = []): self
    {
        return new self($key, $subject, $value, $unit, self::INFO, null, $detail);
    }

    /**
     * A fact with its own verdict (a backup line said "FAILED", a receipt is missing) — the reader knows the state.
     *
     * @param  array<string, mixed>  $detail
     */
    public static function fact(string $key, string $state, array $detail = [], string $subject = '', ?float $value = null, ?string $unit = null, ?string $reason = null): self
    {
        return new self($key, $subject, $value, $unit, $state, $reason, $detail);
    }

    /**
     * ⛔ The host does not give this — with the reason, never a stand-in number.
     *
     * @param  array<string, mixed>  $detail
     */
    public static function unavailable(string $key, string $reason, string $subject = '', array $detail = []): self
    {
        return new self($key, $subject, null, null, self::UNAVAILABLE, $reason, $detail);
    }

    /**
     * The same reading said about another host-level thing (the collector copies host facts onto `scope`).
     *
     * @param  array<string, mixed>  $extra
     */
    public function with(array $extra): self
    {
        return new self($this->key, $this->subject, $this->value, $this->unit, $this->state, $this->reason, $extra + $this->detail);
    }

    /**
     * The same reading with another verdict (a red backup row that is being fixed shows amber) — what it was stays in `$extra`.
     *
     * @param  array<string, mixed>  $extra
     */
    public function judged(string $state, ?string $reason, array $extra = []): self
    {
        return new self($this->key, $this->subject, $this->value, $this->unit, $state, $reason, $extra + $this->detail);
    }

    public function isAvailable(): bool
    {
        return $this->state !== self::UNAVAILABLE;
    }
}
