<?php


/** Expected tool refusal, without exposing the protected object's identity. */
class aida_exception_SecretFolder extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Aida cannot access secret folders or their contents.');
    }
}
