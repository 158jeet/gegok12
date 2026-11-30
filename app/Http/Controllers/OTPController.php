<?php
/**
 * SPDX-License-Identifier: MIT
 * (c) 2025 GegoSoft Technologies and GegoK12 Contributors
 */
namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use App\Http\Requests\OTPRequest;
use App\Models\Authentication;
use Illuminate\Http\Request;
use App\Models\User;
use Exception;
use Log;

class OTPController extends Controller
{
    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
        return view('/admin/otp/create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(OTPRequest $request)
    {
        $verified = \DB::transaction(function () use ($request): bool {
            $authentication = Authentication::query()
                ->where('user_id', Auth::id())
                ->where('status', 0)
                ->where('type', 'register')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if (!$authentication
                || !hash_equals((string) $authentication->token, (string) $request->input('otp'))
                || !$authentication->ip_address
                || !hash_equals((string) $authentication->ip_address, (string) $request->ip())
                || !$authentication->expires_on
                || \Carbon\Carbon::parse($authentication->expires_on)->isPast()) {
                return false;
            }

            $consumed = Authentication::query()
                ->whereKey($authentication->id)
                ->where('status', 0)
                ->update(['status' => 1, 'updated_at' => now()]);

            if ($consumed !== 1) {
                return false;
            }

            $user = User::query()->whereKey(Auth::id())->lockForUpdate()->first();
            if (!$user) {
                throw new \RuntimeException('OTP user no longer exists.');
            }

            $user->mobile_verification_code = $authentication->token;
            $user->mobile_verified = 1;
            $user->mobile_verified_at = now();
            $user->save();

            return true;
        });

        if (!$verified) {
            return redirect()->back()->with('failmessage', trans('messages.otp_failure_msg'));
        }

        return redirect('/admin/dashboard')->with('successmessage', trans('messages.mobile_verify_success_msg'));
    }}