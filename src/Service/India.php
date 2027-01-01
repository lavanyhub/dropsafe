<?php

declare(strict_types=1);

namespace DropSafe\Service;

/** States for the address form, and a first guess from the PIN code. The customer can always change it. */
final class India
{
    public const STATES = [
        'Andaman and Nicobar Islands', 'Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chandigarh', 'Chhattisgarh',
        'Dadra and Nagar Haveli and Daman and Diu', 'Delhi', 'Goa', 'Gujarat', 'Haryana', 'Himachal Pradesh', 'Jammu and Kashmir',
        'Jharkhand', 'Karnataka', 'Kerala', 'Ladakh', 'Lakshadweep', 'Madhya Pradesh', 'Maharashtra', 'Manipur', 'Meghalaya',
        'Mizoram', 'Nagaland', 'Odisha', 'Puducherry', 'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu', 'Telangana', 'Tripura',
        'Uttar Pradesh', 'Uttarakhand', 'West Bengal',
    ];
    private const EXACT = [
        '160' => 'Chandigarh', '194' => 'Ladakh', '246' => 'Uttarakhand', '248' => 'Uttarakhand', '249' => 'Uttarakhand',
        '263' => 'Uttarakhand', '403' => 'Goa', '605' => 'Puducherry', '682' => 'Kerala', '737' => 'Sikkim',
        '744' => 'Andaman and Nicobar Islands', '793' => 'Meghalaya', '794' => 'Meghalaya', '795' => 'Manipur', '796' => 'Mizoram',
        '797' => 'Nagaland', '798' => 'Nagaland', '799' => 'Tripura', '814' => 'Jharkhand', '815' => 'Jharkhand',
        '816' => 'Jharkhand', '822' => 'Jharkhand', '825' => 'Jharkhand', '826' => 'Jharkhand', '827' => 'Jharkhand',
        '828' => 'Jharkhand', '829' => 'Jharkhand',
    ];
    /** From two digits, up to and including two digits. */
    private const RANGES = [
        [11, 11, 'Delhi'], [12, 13, 'Haryana'], [14, 16, 'Punjab'], [17, 17, 'Himachal Pradesh'], [18, 19, 'Jammu and Kashmir'],
        [20, 28, 'Uttar Pradesh'], [30, 34, 'Rajasthan'], [36, 39, 'Gujarat'], [40, 44, 'Maharashtra'], [45, 48, 'Madhya Pradesh'],
        [49, 49, 'Chhattisgarh'], [50, 50, 'Telangana'], [51, 53, 'Andhra Pradesh'], [56, 59, 'Karnataka'], [60, 64, 'Tamil Nadu'],
        [67, 69, 'Kerala'], [70, 74, 'West Bengal'], [75, 77, 'Odisha'], [78, 78, 'Assam'], [79, 79, 'Arunachal Pradesh'],
        [80, 82, 'Bihar'], [83, 83, 'Jharkhand'], [84, 85, 'Bihar'],
    ];

    public static function stateFor(string $pincode): string
    {
        $exact = self::EXACT[substr($pincode, 0, 3)] ?? null;
        if ($exact !== null) {
            return $exact;
        }
        $zone = (int) substr($pincode, 0, 2);
        foreach (self::RANGES as [$from, $to, $state]) {
            if ($zone >= $from && $zone <= $to) {
                return $state;
            }
        }

        return '';
    }
}
