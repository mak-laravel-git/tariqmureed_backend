<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Support\AdSenseCredentials;

class SaveAdSenseClientRequest extends SaveGoogleClientRequest
{
    protected function credentials(): string
    {
        return AdSenseCredentials::class;
    }
}
