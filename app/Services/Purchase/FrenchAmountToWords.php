<?php

namespace App\Services\Purchase;

class FrenchAmountToWords
{
    private $units = [
        0 => 'zéro',
        1 => 'un',
        2 => 'deux',
        3 => 'trois',
        4 => 'quatre',
        5 => 'cinq',
        6 => 'six',
        7 => 'sept',
        8 => 'huit',
        9 => 'neuf',
        10 => 'dix',
        11 => 'onze',
        12 => 'douze',
        13 => 'treize',
        14 => 'quatorze',
        15 => 'quinze',
        16 => 'seize',
    ];

    public function convert(float $amount): string
    {
        $amount = (int) round($amount);

        if ($amount < 0) {
            return 'moins ' . $this->convert(abs($amount));
        }

        return ucfirst($this->integerToWords($amount)) . ' francs CFA';
    }

    private function integerToWords(int $number): string
    {
        if ($number <= 16) {
            return $this->units[$number];
        }

        if ($number < 100) {
            return $this->underHundred($number);
        }

        if ($number < 1000) {
            $hundreds = intdiv($number, 100);
            $remainder = $number % 100;

            if ($hundreds === 1) {
                $result = 'cent';
            } else {
                $result = $this->integerToWords($hundreds) . ' cent';
            }

            if ($remainder === 0 && $hundreds > 1) {
                return $result . 's';
            }

            return $result . (
                $remainder > 0
                    ? ' ' . $this->integerToWords($remainder)
                    : ''
            );
        }

        if ($number < 1000000) {
            $thousands = intdiv($number, 1000);
            $remainder = $number % 1000;

            $result = $thousands === 1
                ? 'mille'
                : $this->integerToWords($thousands) . ' mille';

            return $result . (
                $remainder > 0
                    ? ' ' . $this->integerToWords($remainder)
                    : ''
            );
        }

        if ($number < 1000000000) {
            $millions = intdiv($number, 1000000);
            $remainder = $number % 1000000;

            $result = $this->integerToWords($millions)
                . ' million';

            if ($millions > 1) {
                $result .= 's';
            }

            return $result . (
                $remainder > 0
                    ? ' ' . $this->integerToWords($remainder)
                    : ''
            );
        }

        $billions = intdiv($number, 1000000000);
        $remainder = $number % 1000000000;

        $result = $this->integerToWords($billions)
            . ' milliard';

        if ($billions > 1) {
            $result .= 's';
        }

        return $result . (
            $remainder > 0
                ? ' ' . $this->integerToWords($remainder)
                : ''
        );
    }

    private function underHundred(int $number): string
    {
        if ($number <= 16) {
            return $this->units[$number];
        }

        if ($number < 20) {
            return 'dix-' . $this->units[$number - 10];
        }

        if ($number < 70) {
            $tens = intdiv($number, 10);
            $unit = $number % 10;

            $tensWords = [
                2 => 'vingt',
                3 => 'trente',
                4 => 'quarante',
                5 => 'cinquante',
                6 => 'soixante',
            ];

            $result = $tensWords[$tens];

            if ($unit === 1) {
                return $result . ' et un';
            }

            return $result . (
                $unit > 0
                    ? '-' . $this->integerToWords($unit)
                    : ''
            );
        }

        if ($number < 80) {
            $remainder = $number - 60;

            return $remainder === 11
                ? 'soixante et onze'
                : 'soixante-' . $this->integerToWords($remainder);
        }

        if ($number === 80) {
            return 'quatre-vingts';
        }

        $remainder = $number - 80;

        return 'quatre-vingt-' . $this->integerToWords($remainder);
    }
}