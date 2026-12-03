<?php

namespace App\Http\Controllers;

use App\Http\Resources\StoreSettingResource;
use App\Services\SettingsService;

class StoreSettingController extends Controller
{
    /**
     * Business details and counter rules every signed-in screen needs (receipts, POS hints).
     */
    public function show(SettingsService $settings): StoreSettingResource
    {
        return new StoreSettingResource($settings->current());
    }
}
