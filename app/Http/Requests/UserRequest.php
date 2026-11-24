<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isAdmin();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower(trim((string) $this->input('email'))),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    public function rules(): array
    {
        $user = $this->route('user'); // null saat buat, model saat ubah

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'role' => ['required', Rule::in(['admin', 'operator', 'customer'])],
            'is_active' => ['boolean'],
            // Wajib saat membuat user; saat mengubah, kosong berarti password tidak diganti.
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $target = $this->route('user');

            // Mencegah admin mengunci dirinya sendiri.
            if ($target && $target->is($this->user()) && (! $this->boolean('is_active') || $this->input('role') !== 'admin')) {
                $validator->errors()->add('role', 'Kamu tidak bisa menonaktifkan atau menurunkan role akunmu sendiri.');
            }
        });
    }
}