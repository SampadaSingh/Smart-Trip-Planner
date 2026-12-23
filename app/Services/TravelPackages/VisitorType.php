<?php

namespace App\Services\TravelPackages;

/** Whose rates to show. Only the nationality saved on the account counts; a visitor cannot pick. */
final class VisitorType
{
    public const OPTIONS = ['nepali' => 'Nepali citizen', 'foreigner' => 'Foreign visitor'];

    /** Null for a guest or an account with no nationality, who is shown no rate at all. */
    public static function current(): ?string
    {
        return request()->user()?->nationality;
    }
}
