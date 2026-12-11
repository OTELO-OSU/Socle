<?php

namespace App\Exception\auth;

class UtilisateurOAuthExistePasException extends \Exception
{
    protected $payload;
    protected $token;
    protected $message = "Veuillez renseigner ces informations finaliser votre compte";
    protected $code = 200;

    public function __construct(string $token, ?string $email, ?string $prenom, ?string $nom)
    {
        parent::__construct();
        $this->token = $token;
        $this->payload = \base64_encode(json_encode([
            "email" => $email,
            "prenom" => $prenom,
            "nom" => $nom,
            "code" => $this->code,
        ]));
    }

    public function getPayload(): string
    {
        return $this->payload;
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function getMessageb64(): string
    {
        return \base64_encode($this->message);
    }
}
