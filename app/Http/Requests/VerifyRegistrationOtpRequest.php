<?php

namespace App\Http\Requests;

/**
 * Same payload as the login OTP step: { verification_token, otp }.
 */
class VerifyRegistrationOtpRequest extends VerifyLoginOtpRequest {}
