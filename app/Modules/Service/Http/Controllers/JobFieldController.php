<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\CustomFieldService;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\JobFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ৬৭ — যন্ত্রের ধরন ধরে জমার ফর্মের নিজস্ব ঘর বানানো আর অবসর ([[JobFields]])।
 * ⛔ সার্ভিসের ম্যানেজারের চাবিতে (`service.settings.manage`), সেটিংয়ের অন্য পাতাগুলোর মতো।
 */
class JobFieldController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly JobFields $fields) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.settings.manage')];
    }

    public function index(Request $request): View
    {
        return view('service::settings.fields', [
            'menu' => $this->menu->forUser($request->user()),
            'groups' => collect(JobCard::DEVICE_TYPES)->mapWithKeys(fn (string $t) => [$t => $this->fields->all($t)])->all(),
            'types' => collect(CustomFieldService::TYPES)->mapWithKeys(fn (string $t) => [$t => __('service::field.cf_type.'.$t)])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'device_type' => ['required', Rule::in(JobCard::DEVICE_TYPES)],
            'key' => ['required', 'string', 'max:64'],
            'label_en' => ['required', 'string', 'max:120'],
            'label_bn' => ['nullable', 'string', 'max:120'],
            'type' => ['required', Rule::in(CustomFieldService::TYPES)],
            'options' => ['nullable', 'string', 'max:1000'],
            'is_required' => ['nullable', 'boolean'],
        ]);
        $this->fields->add((string) $data['device_type'], [...$data, 'is_required' => $request->boolean('is_required')]);

        return redirect()->route('service.fields')->with('saved', __('service::message.cf_added'));
    }

    public function toggle(string $type, int $field): RedirectResponse
    {
        abort_unless(in_array($type, JobCard::DEVICE_TYPES, true), 404);
        $done = $this->fields->toggle($type, $field);

        return redirect()->route('service.fields')->with('saved', __($done->is_active ? 'service::message.cf_back' : 'service::message.cf_retired'));
    }
}
