<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use Illuminate\Validation\Rules\Unique;

class UpdateEmployeeRequest extends StoreEmployeeRequest
{
    /**
     * The employee being edited may keep their own linked account.
     */
    protected function uniqueUserRule(): Unique
    {
        return parent::uniqueUserRule()->ignore($this->route('employee'));
    }
}
