<?php

declare(strict_types=1);

namespace DropSafe\Service;

/** Signed links, so a customer can open their own order without a password and nobody can guess another one. */
final class Links
{
    public function __construct(private readonly string $baseUrl, private readonly string $key)
    {
    }

    public function base(): string
    {
        return $this->baseUrl;
    }

    public function track(string $publicId): string
    {
        return "$this->baseUrl/track/$publicId?k=" . $this->sign('track', $publicId);
    }

    public function review(string $publicId): string
    {
        return "$this->baseUrl/review/$publicId?k=" . $this->sign('review', $publicId);
    }

    public function unsubscribe(string $email): string
    {
        $data = rtrim(strtr(base64_encode($email), '+/', '-_'), '=');

        return "$this->baseUrl/unsubscribe?e=$data&k=" . $this->sign('stop', $email);
    }

    public function join(string $email): string
    {
        $data = rtrim(strtr(base64_encode($email), '+/', '-_'), '=');

        return "$this->baseUrl/join?e=$data&k=" . $this->sign('join', $email);
    }

    public function valid(string $purpose, string $subject, string $given): bool
    {
        return hash_equals($this->sign($purpose, $subject), $given);
    }

    private function sign(string $purpose, string $subject): string
    {
        return substr(hash_hmac('sha256', "$purpose|$subject", $this->key), 0, 32);
    }
}
