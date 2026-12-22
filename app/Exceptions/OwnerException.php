<?php

namespace App\Exceptions;

use Exception;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class OwnerException extends Exception
{
    public function __construct(string $message = 'Your not the owner for this resource.')
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'status' => 'Forbidden',
            'message' => $this->getMessage(),
        ], Response::HTTP_FORBIDDEN);
    }
}
