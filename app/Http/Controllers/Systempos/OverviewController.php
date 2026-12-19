<?php

namespace App\Http\Controllers\Systempos;

use App\Services\Settings;
use App\Services\Systempos\Inventory;
use Illuminate\Http\JsonResponse;
use App\Services\Systempos\PosPerms;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** الشاشة الرئيسية لنقطة البيع + بيانات الإعداد (المدير، الصلاحيات، الأقسام) */
class OverviewController extends Base
{
    /** GET systempos/boot — أول طلب عند فتح /systempos أو شاشة نقطة البيع في التطبيق */
    public function boot(Request $request, Settings $settings): JsonResponse
    {
        $a = $request->user('admin');
        $store = $settings->get('store');
        $manage = $this->seesCost($request);   // يراعي الكاشير بالرمز PIN (لا يرى التكلفة حتى على جهاز المالك)

        return response()->json([
            'ready' => Inventory::complete(),
            'admin' => ['id' => $a->id, 'name' => $a->name, 'role' => $a->role],
            'can' => self::bootCan($a, $this->posUser($request), $manage),
            'store' => ['name' => $store['name'] ?? '', 'logo' => $store['logo'] ?? null, 'currency' => 'د.ك'],
            'categories' => DB::table('categories')->orderBy('name_ar')->get(['id', 'name_ar as name', 'parent_id']),
            'brands' => DB::table('brands')->orderBy('name')->get(['id', 'name']),
            'version' => 1,
            'phase' => 3,
        ]);
    }

    /** ما تعرضه الواجهة (القائمة والأزرار): للكاشير حسب صلاحياته (PosPerms)، وإلا حسب دور المدير */
    private static function bootCan($a, ?object $u, bool $manage): array
    {
        if ($u) {
            $p = PosPerms::of($u);
            $mgr = $u->role === 'manager';

            return $p + [
                'see_cost' => $p['see_cost'], 'edit_products' => $p['products'], 'suppliers' => $p['purchases'],
                'count' => true, 'apply_count' => $p['products'], 'settings' => $mgr,
                'delete_payments' => $a->role === 'owner' && $mgr,
            ];
        }
        $owner = in_array($a->role, ['owner', 'manager'], true);

        return array_fill_keys(array_keys(PosPerms::KEYS), $manage) + [
            'view_sales' => true, 'collect' => true,
            'see_cost' => $manage, 'edit_products' => $manage, 'suppliers' => $manage,
            'count' => true, 'apply_count' => $manage, 'settings' => $owner,
            'delete_payments' => $a->role === 'owner',
        ];
    }
}
