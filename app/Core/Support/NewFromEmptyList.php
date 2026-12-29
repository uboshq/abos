<?php

declare(strict_types=1);

namespace App\Core\Support;

use App\Core\Engines\Map\MapEngine;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Facades\Route;

/**
 * ⭐ একেবারে খালি তালিকার পরের কাজ — "নতুন বানান" (অডিট ২৭ সেপ্টেম্বর খ C-06; ৩০ ডিসেম্বর ২০২৬)।
 *
 * `customer.index`-এর জোড়া `customer.create`: রুটটা থাকলে, ঠিকানায় কিছু না লাগলে, আর মানুষটার চাবি থাকলে তবেই।
 * ⛔ যে রুটে কোনো `can:` নেই তার বোতাম নেই — কন্ট্রোলার ভেতরে আটকালে বোতামটা ৪০৩-এ নিত।
 * ⓘ কেবল পাতায় ভাগ করা তালিকায় (পাতার মূল তালিকা) — পাশের ছোট ছকে নয়।
 */
final class NewFromEmptyList
{
    /** @return array{label: string, url: string}|null */
    public static function action(mixed $rows): ?array
    {
        $here = (string) request()->route()?->getName();
        $user = auth()->user();

        if (! $rows instanceof Paginator || $user === null || ! str_ends_with($here, '.index')) {
            return null;
        }

        $name = substr($here, 0, -strlen('index')).'create';
        $route = Route::getRoutes()->getByName($name);

        if ($route === null || $route->parameterNames() !== [] || Tenancy::hides($name, [])) {
            return null;
        }

        $locked = array_filter($route->gatherMiddleware(), fn (mixed $m): bool => is_string($m) && str_starts_with($m, 'can:') && ! str_contains($m, ','));

        if ($locked === [] || ! app(MapEngine::class)->mayOpen($user, $name)) {
            return null;
        }

        return ['label' => (string) __('core.empty.create'), 'url' => route($name)];
    }
}
