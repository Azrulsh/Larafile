<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateFoldersRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            
            'name' => 'required|string|max:255',
        ];
    }
}
