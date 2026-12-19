<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreFilesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('file_create');
    }

    public function rules(): array
    {
        return [
            'folder_id' => 'required|integer|min:1',
            'filename_id' => 'required|array|min:1',
            'filename_id.*' => 'required|integer|min:1|distinct',
        ];
    }
}
