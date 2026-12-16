<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DevLocks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** صفحة «المطوّر» في لوحة التحكم: قفل/فتح أقسام اللوحة — حساب المطوّر فقط (admins.is_developer) */
class DeveloperController extends Controller
{
    private function deny(Request $request): ?JsonResponse
    {
        return DevLocks::isDeveloper($request->user('admin'))
            ? null
            : response()->json(['error' => ['message' => 'ليست لديك صلاحية لهذا الإجراء.']], 403);
    }

    private function payload(): array
    {
        $list = fn (array $items) => array_map(fn ($k, $l) => ['key' => $k, 'label' => $l], array_keys($items), $items);

        return ['sections' => $list(DevLocks::SECTIONS), 'pos_pages' => $list(DevLocks::POS_PAGES), 'locked' => DevLocks::locked()];
    }

    /** GET admin/developer */
    public function show(Request $request): JsonResponse
    {
        return $this->deny($request) ?? response()->json($this->payload());
    }

    /** PUT admin/developer {locked: [مفاتيح]} */
    public function update(Request $request): JsonResponse
    {
        if ($r = $this->deny($request)) {
            return $r;
        }
        $data = $request->validate(['locked' => ['present', 'array'], 'locked.*' => ['string', 'max:40']]);
        DevLocks::save($data['locked']);

        return response()->json(['message' => 'تم حفظ أقسام اللوحة.'] + $this->payload());
    }
}
