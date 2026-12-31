<?php

declare(strict_types=1);

namespace App\Core\Services\Backup;

use RuntimeException;

/**
 * ⭐ সার্ভারের বাইরে যাওয়া ব্যাকআপে তালা (৩১ ডিসেম্বর ২০২৬)।
 *
 * ── কোন কপিতে, আর কেন সবটায় নয় ──────────────────────────────────────
 * পেনড্রাইভ, অন্য মেশিন বা ক্লাউডের কপি হারালে সব কোম্পানির পুরো খাতা অন্যের হাতে যায় — তালা সেখানেই। ⓘ সার্ভারের নিজের কপি খোলা
 * থাকে: পাশেই আসল ডাটাবেস, আর রাতের যাচাই, deploy-এর ফেরানো ও যে মেশিন ওটা টেনে নিয়ে খুলে দেখে — তিনটাই খোলা ফাইল চায়।
 *
 * ── ⛔ চাবি (`ABOS_BACKUP_KEY`) ───────────────────────────────────────
 * খালি = তালা বন্ধ, আগের মতোই। ⛔ চাবি আছে কিন্তু ভুল গড়নের — তখন খোলা কপি যায় না, কপিটাই ব্যর্থ হয় আর বলা হয়।
 * ⚠️ চাবি হারালে তালা দেওয়া কপি আর কোনোদিন খোলে না; তাই চাবি সার্ভারের বাইরেও থাকতে হয়, কিন্তু কপির সাথে নয়।
 *
 * ⓘ ছক: MAGIC · চাবির চিহ্ন (৮ বাইট) · secretstream-এর মাথা · 1 MB-র টুকরো (XChaCha20-Poly1305)। শেষ টুকরোয় FINAL দাগ, তাই মাঝপথে
 *    কাটা বা বদলানো ফাইল খোলে না — অর্ধেক খাতা নীরবে ফেরে না।
 */
final class BackupSeal
{
    public const SUFFIX = '.lock';

    private const MAGIC = "ABOSLOCK1\n";

    private const CHUNK = 1048576;

    public function isOn(): bool
    {
        return trim((string) config('abos.backup.key')) !== '';
    }

    public static function newKey(): string
    {
        return 'base64:'.base64_encode(random_bytes(SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES));
    }

    /** চাবির চিহ্ন — কোন চাবি তা চেনা যায়, চাবিটা জানা যায় না */
    public function keyMark(): string
    {
        return bin2hex($this->mark($this->key()));
    }

    public static function isSealed(string $file): bool
    {
        $in = @fopen($file, 'rb');

        if ($in === false) {
            return false;
        }

        $head = fread($in, strlen(self::MAGIC));
        fclose($in);

        return $head === self::MAGIC;
    }

    /**
     * তালা দেওয়া কপি বানানো — আর তক্ষুনি খুলে মিলিয়ে দেখা। ⛔ যে তালা খোলে কি না দেখা হয়নি, সেটা ব্যাকআপ নয়।
     */
    public function seal(string $source, string $target): void
    {
        $key = $this->key();
        $part = $target.'.part';
        $in = $this->open($source, 'rb');

        try {
            $out = $this->open($part, 'wb');

            try {
                [$state, $head] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
                $mark = $this->mark($key);
                $this->write($out, self::MAGIC.$mark.$head, $part);
                $left = (int) filesize($source);

                do {
                    $plain = $this->take($in, min(self::CHUNK, $left), $source);
                    $left -= strlen($plain);
                    $tag = $left > 0 ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
                    $this->write($out, sodium_crypto_secretstream_xchacha20poly1305_push($state, $plain, self::MAGIC.$mark, $tag), $part);
                } while ($left > 0);
            } finally {
                fclose($out);
            }

            $hash = hash_init('sha256');
            $this->read($part, function (string $plain) use ($hash): void {
                hash_update($hash, $plain);
            });

            if (! hash_equals((string) hash_file('sha256', $source), hash_final($hash)) || ! @rename($part, $target)) {
                throw new RuntimeException(__('backup::error.lock_check_failed', ['file' => basename($source)]));
            }
        } finally {
            fclose($in);
            @unlink($part);
        }
    }

    /** তালা খুলে সাধারণ ফাইল — ভুল চাবি, কাটা বা বদলানো ফাইলে থামে, আর অর্ধেক ফাইল রেখে যায় না */
    public function unseal(string $source, string $target): void
    {
        $out = $this->open($target, 'wb');
        $done = false;

        try {
            $this->read($source, function (string $plain) use ($out, $target): void {
                $this->write($out, $plain, $target);
            });
            $done = true;
        } finally {
            fclose($out);

            if (! $done) {
                @unlink($target);
            }
        }
    }

    /** @param  callable(string): void  $sink */
    private function read(string $source, callable $sink): void
    {
        $key = $this->key();
        $in = $this->open($source, 'rb');

        try {
            $markSize = 8;
            $headSize = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES;
            $front = $this->take($in, strlen(self::MAGIC) + $markSize + $headSize, $source);
            $mark = substr($front, strlen(self::MAGIC), $markSize);

            if (! str_starts_with($front, self::MAGIC)) {
                throw new RuntimeException(__('backup::error.not_locked', ['file' => basename($source)]));
            }

            if (! hash_equals($mark, $this->mark($key))) {
                throw new RuntimeException(__('backup::error.wrong_key', ['file' => basename($source), 'mark' => bin2hex($mark)]));
            }

            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull(substr($front, -$headSize), $key);
            $left = (int) filesize($source) - strlen($front);
            $ended = false;

            while ($left > 0 && ! $ended) {
                $sealed = $this->take($in, min(self::CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES, $left), $source);
                $left -= strlen($sealed);
                $got = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $sealed, self::MAGIC.$mark);

                if ($got === false) {
                    throw new RuntimeException(__('backup::error.lock_broken', ['file' => basename($source)]));
                }

                [$plain, $tag] = $got;
                $sink($plain);
                $ended = $tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
            }

            if (! $ended || $left > 0) {
                throw new RuntimeException(__('backup::error.lock_broken', ['file' => basename($source)]));
            }
        } finally {
            fclose($in);
        }
    }

    private function key(): string
    {
        $raw = trim((string) config('abos.backup.key'));

        if ($raw === '') {
            throw new RuntimeException(__('backup::error.no_key'));
        }

        $key = base64_decode(str_starts_with($raw, 'base64:') ? substr($raw, 7) : $raw, true);

        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException(__('backup::error.bad_key'));
        }

        return $key;
    }

    private function mark(string $key): string
    {
        return substr(hash_hmac('sha256', 'abos-backup-key-mark', $key, true), 0, 8);
    }

    /** @return resource */
    private function open(string $file, string $mode)
    {
        $handle = @fopen($file, $mode);

        if ($handle === false) {
            throw new RuntimeException(__('backup::error.read_failed', ['file' => basename($file)]));
        }

        return $handle;
    }

    /**
     * ঠিক এত বাইট — কম এলে ফাইলটা মাঝপথে কাটা।
     *
     * @param  resource  $in
     */
    private function take($in, int $bytes, string $file): string
    {
        $got = '';

        while (strlen($got) < $bytes) {
            $more = fread($in, $bytes - strlen($got));

            if ($more === false || $more === '') {
                throw new RuntimeException(__('backup::error.lock_broken', ['file' => basename($file)]));
            }

            $got .= $more;
        }

        return $got;
    }

    /** @param  resource  $out */
    private function write($out, string $bytes, string $file): void
    {
        if (fwrite($out, $bytes) !== strlen($bytes)) {
            throw new RuntimeException(__('backup::error.copy_failed', ['path' => basename($file)]));
        }
    }
}
