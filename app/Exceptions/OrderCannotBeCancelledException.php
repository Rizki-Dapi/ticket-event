<?php

namespace App\Exceptions;

use Exception;
use Symfony\Component\HttpFoundation\JsonResponse;

class OrderCannotBeCancelledException extends Exception
{
    public function __construct(string $message = 'This Order Cannot be Cancelled.')
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'error' => 'Conflict',
            'message' => $this->getMessage(),
        ], 409);
    }
}
