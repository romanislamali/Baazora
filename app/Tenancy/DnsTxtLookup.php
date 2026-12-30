<?php

namespace App\Tenancy;

class DnsTxtLookup
{
    /** @return list<string> */
    public function values(string $name): array
    {
        // A missing record raises a warning; treat it as "no values".
        return array_column(@dns_get_record($name, DNS_TXT) ?: [], 'txt');
    }
}
