<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateFilesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('file_edit');
    }

    public function rules(): array
    {
        return [
            'folder_id' => 'required|integer|min:1',
            'filename_id' => 'sometimes|array:0|size:1',
            'filename_id.*' => 'required|integer|min:1|distinct',
        ];
    }
}
