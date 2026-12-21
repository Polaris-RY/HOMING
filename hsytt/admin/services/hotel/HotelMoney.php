<?php
/**
 * 酒店十进制金额计算工具（基于整数分 / bcmath，禁止使用浮点直接加减乘除）
 */
class HotelMoney
{
    /**
     * 将金额字符串或数字转为整数分
     */
    public static function toCents($amount)
    {
        $str = trim((string)$amount);
        if ($str === '' || !preg_match('/^-?\d+(\.\d+)?$/', $str)) {
            throw new HotelException('金额格式非法', 422, array('amount' => '金额格式非法'));
        }
        $scaled = bcmul($str, '100', 4);
        return (int)self::roundHalfUp($scaled, 0);
    }

    /**
     * 整数分转两位小数字符串（如 54000 -> "540.00"）
     */
    public static function fromCents($cents)
    {
        $cents = (int)$cents;
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);
        return sprintf('%s%d.%02d', $sign, intdiv($abs, 100), $abs % 100);
    }

    /**
     * 规范化金额字符串至两位小数
     */
    public static function normalize($amount)
    {
        return self::fromCents(self::toCents($amount));
    }

    /**
     * 两个十进制数相乘并四舍五入至指定小数位（ROUND_HALF_UP）
     */
    public static function mulRound($a, $b, $scale = 2)
    {
        $aStr = trim((string)$a);
        $bStr = trim((string)$b);
        if (!preg_match('/^-?\d+(\.\d+)?$/', $aStr) || !preg_match('/^-?\d+(\.\d+)?$/', $bStr)) {
            throw new HotelException('计算参数格式非法', 422);
        }
        $prod = bcmul($aStr, $bStr, $scale + 6);
        return self::roundHalfUp($prod, $scale);
    }

    /**
     * 十进制加法（两位小数）
     */
    public static function add($a, $b)
    {
        return bcadd(self::normalize($a), self::normalize($b), 2);
    }

    /**
     * 十进制减法（两位小数）
     */
    public static function sub($a, $b)
    {
        return bcsub(self::normalize($a), self::normalize($b), 2);
    }

    /**
     * 相反数（两位小数）
     */
    public static function negate($a)
    {
        return self::sub('0.00', $a);
    }

    /**
     * 比较两个金额（-1, 0, 1）
     */
    public static function cmp($a, $b)
    {
        return bccomp(self::normalize($a), self::normalize($b), 2);
    }

    /**
     * 四舍五入（对称半入，避免 PHP 浮点误差）
     */
    public static function roundHalfUp($numberStr, $precision = 2)
    {
        $numberStr = trim((string)$numberStr);
        $isNeg = (strpos($numberStr, '-') === 0);
        $abs = $isNeg ? substr($numberStr, 1) : $numberStr;
        $parts = explode('.', $abs, 2);
        $intPart = $parts[0] === '' ? '0' : $parts[0];
        $frac = isset($parts[1]) ? $parts[1] : '';

        if ($precision <= 0) {
            $nextDigit = strlen($frac) > 0 ? (int)$frac[0] : 0;
            $res = ($nextDigit >= 5) ? bcadd($intPart, '1', 0) : $intPart;
            return ($isNeg && $res !== '0') ? '-' . $res : $res;
        }

        $padded = str_pad($frac, $precision + 1, '0');
        $keep = substr($padded, 0, $precision);
        $nextDigit = (int)$padded[$precision];
        $base = $intPart . '.' . $keep;
        if ($nextDigit >= 5) {
            $inc = '0.' . str_repeat('0', $precision - 1) . '1';
            $base = bcadd($base, $inc, $precision);
        }
        return ($isNeg && bccomp($base, '0', $precision) !== 0) ? '-' . $base : $base;
    }
}
