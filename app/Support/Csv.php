<?php

namespace App\Support;

/** Cell values for CSV files that are opened in Excel. */
class Csv
{
    /** Stops text typed into a public form from running as an Excel formula. */
    public static function text(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    /** Keeps the leading zero. Only for validated digits. */
    public static function phone(string $digits): string
    {
        return '="'.$digits.'"';
    }
}
