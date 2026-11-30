<?php

namespace App\Http\Requests;

use App\Models\Authentication;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class OTPRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::check();
    }

    public function rules(): array
    {
        return [
            'otp' => [
                'required',
                'string',
                'max:12',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $authentication = Authentication::query()
                        ->where('user_id', Auth::id())
                        ->where('status', 0)
                        ->where('type', 'register')
                        ->orderByDesc('id')
                        ->first();

                    if (!$authentication) {
                        $fail('No active verification code was found. Request a new code.');
                        return;
                    }

                    if (!hash_equals((string) $authentication->token, (string) $value)) {
                        $fail('Invalid OTP.');
                        return;
                    }

                    if (!$authentication->ip_address
                        || !hash_equals((string) $authentication->ip_address, (string) $this->ip())) {
                        $fail('The verification code is not valid for this connection.');
                        return;
                    }

                    if (!$authentication->expires_on
                        || Carbon::parse($authentication->expires_on)->isPast()) {
                        $fail('OTP Expired.');
                    }
                },
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'otp.required' => 'Enter the verification code.',
            'otp.string' => 'Invalid OTP.',
            'otp.max' => 'Invalid OTP.',
        ];
    }
}
