<?php

namespace App\Support;

class IndianStates
{
    /**
     * All Indian States and Union Territories keyed by 2-digit GST State Code.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        return [
            '01' => 'Jammu & Kashmir',
            '02' => 'Himachal Pradesh',
            '03' => 'Punjab',
            '04' => 'Chandigarh',
            '05' => 'Uttarakhand',
            '06' => 'Haryana',
            '07' => 'Delhi',
            '08' => 'Rajasthan',
            '09' => 'Uttar Pradesh',
            '10' => 'Bihar',
            '11' => 'Sikkim',
            '12' => 'Arunachal Pradesh',
            '13' => 'Nagaland',
            '14' => 'Manipur',
            '15' => 'Mizoram',
            '16' => 'Tripura',
            '17' => 'Meghalaya',
            '18' => 'Assam',
            '19' => 'West Bengal',
            '20' => 'Jharkhand',
            '21' => 'Odisha',
            '22' => 'Chhattisgarh',
            '23' => 'Madhya Pradesh',
            '24' => 'Gujarat',
            '26' => 'Dadra & Nagar Haveli and Daman & Diu',
            '27' => 'Maharashtra',
            '29' => 'Karnataka',
            '30' => 'Goa',
            '31' => 'Lakshadweep',
            '32' => 'Kerala',
            '33' => 'Tamil Nadu',
            '34' => 'Puducherry',
            '35' => 'Andaman & Nicobar Islands',
            '36' => 'Telangana',
            '37' => 'Andhra Pradesh',
            '38' => 'Ladakh',
            '97' => 'Other Territory',
        ];
    }

    /**
     * Check whether a state string matches one of the standard state names.
     */
    public static function contains(?string $state): bool
    {
        if (!$state) {
            return false;
        }
        return in_array($state, array_values(self::all()), true);
    }

    /**
     * Format a state name with its GST code if known.
     */
    public static function labelFor(?string $state): string
    {
        if (!$state) {
            return '-';
        }
        $code = array_search($state, self::all(), true);
        return $code !== false ? "{$state} ({$code})" : $state;
    }
}
