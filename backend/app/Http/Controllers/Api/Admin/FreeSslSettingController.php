<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Services\Ssl\FreeSsl;
use Illuminate\Http\Request;

/** Admin switch: may clients activate free SSL themselves? See FreeSsl. */
class FreeSslSettingController extends Controller
{
    public function show()
    {
        return response()->json(['enabled' => FreeSsl::isEnabled()]);
    }

    public function update(Request $request)
    {
        $enabled = $request->boolean('enabled');
        $request->validate(['enabled' => ['required', 'boolean']]);
        $before = FreeSsl::isEnabled();

        AppSetting::put(FreeSsl::SETTING_KEY, $enabled);

        if ($before !== $enabled) {
            AuditLog::query()->create([
                'staff_user_id' => $request->user()->id,
                'action' => 'free_ssl_setting_changed',
                'reason' => 'Free SSL '.($enabled ? 'turned on' : 'paused').' for clients.',
                'before_state' => ['enabled' => $before],
                'after_state' => ['enabled' => $enabled],
                'source' => 'admin',
                'notify_client' => false,
            ]);
        }

        return $this->show();
    }
}
