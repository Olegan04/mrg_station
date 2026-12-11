<?php

namespace App\Service\Analytics;

/**
 * Итеративный radix-2 FFT (Кули-Тьюки) с.bit-reversal.
 * Массивы передаются по ссылке и заполняются спектром.
 */
class Fft
{
    /** @param float[] $re @param float[] $im — длины равны 2^m */
    public static function transform(array &$re, array &$im): void
    {
        $n = count($re);
        if ($n < 2 || ($n & ($n - 1)) !== 0) {
            throw new \InvalidArgumentException('FFT: длина должна быть степенью двойки');
        }
        // bit-reversal перестановка
        for ($i = 1, $j = 0; $i < $n; $i++) {
            $bit = $n >> 1;
            for (; $j & $bit; $bit >>= 1) {
                $j ^= $bit;
            }
            $j ^= $bit;
            if ($i < $j) {
                self::swap($re, $i, $j);
                self::swap($im, $i, $j);
            }
        }
        // бабочки
        for ($len = 2; $len <= $n; $len <<= 1) {
            $ang = -2.0 * M_PI / $len;
            $wr = cos($ang);
            $wi = sin($ang);
            for ($i = 0; $i < $n; $i += $len) {
                $cr = 1.0;
                $ci = 0.0;
                $half = $len >> 1;
                for ($k = 0; $k < $half; $k++) {
                    $ur = $re[$i + $k];
                    $ui = $im[$i + $k];
                    $vr = $re[$i + $k + $half] * $cr - $im[$i + $k + $half] * $ci;
                    $vi = $re[$i + $k + $half] * $ci + $im[$i + $k + $half] * $cr;
                    $re[$i + $k] = $ur + $vr;
                    $im[$i + $k] = $ui + $vi;
                    $re[$i + $k + $half] = $ur - $vr;
                    $im[$i + $k + $half] = $ui - $vi;
                    $ncr = $cr * $wr - $ci * $wi;
                    $ci = $cr * $wi + $ci * $wr;
                    $cr = $ncr;
                }
            }
        }
    }

    private static function swap(array &$a, int $i, int $j): void
    {
        $t = $a[$i];
        $a[$i] = $a[$j];
        $a[$j] = $t;
    }
}
