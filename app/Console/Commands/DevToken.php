<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Tymon\JWTAuth\Facades\JWTAuth;

class DevToken extends Command
{
    protected $signature = 'dev:token {email : E-mail of the user to issue a token for}';

    protected $description = 'Print a JWT access token for a user (local/testing only, skips login and OTP)';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('dev:token only runs in the local or testing environment.');

            return self::FAILURE;
        }

        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('User not found: ' . $this->argument('email'));

            return self::FAILURE;
        }

        $this->line(JWTAuth::fromUser($user));

        return self::SUCCESS;
    }
}
