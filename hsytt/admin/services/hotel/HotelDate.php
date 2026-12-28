<?php
/**
 * 酒店日期与营业日工具
 */
class HotelDate
{
    /**
     * 校验 YYYY-MM-DD 格式及真实日历日期
     */
    public static function isValidDate($dateStr)
    {
        if (!is_string($dateStr) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
            return false;
        }
        $parts = explode('-', $dateStr);
        return checkdate((int)$parts[1], (int)$parts[2], (int)$parts[0]);
    }

    /**
     * 计算两个日期之间的晚数（end - start）
     */
    public static function nightsBetween($startDate, $endDate)
    {
        $d1 = new DateTimeImmutable($startDate);
        $d2 = new DateTimeImmutable($endDate);
        return (int)$d1->diff($d2)->format('%r%a');
    }

    /**
     * 日期加减天数
     */
    public static function addDays($dateStr, $days)
    {
        $dt = new DateTimeImmutable($dateStr);
        $sign = $days >= 0 ? '+' : '';
        return $dt->modify($sign . (int)$days . ' days')->format('Y-m-d');
    }

    /**
     * 枚举区间 [start, end) 内每一晚的日期列表
     */
    public static function eachNight($startDate, $endDate)
    {
        $dates = array();
        $cur = $startDate;
        while ($cur < $endDate) {
            $dates[] = $cur;
            $cur = self::addDays($cur, 1);
        }
        return $dates;
    }

    /**
     * 半开区间 [aStart, aEnd) 与 [bStart, bEnd) 是否冲突
     */
    public static function rangesOverlap($aStart, $aEnd, $bStart, $bEnd)
    {
        return ($aStart < $bEnd) && ($aEnd > $bStart);
    }

    /**
     * 获取当前开放营业日（最近一次成功夜审日期 + 1 天，若无则取配置首次营业日）
     */
    public static function getOpenBusinessDate()
    {
        $cfg = Yii::app()->params['hotel']['business'];
        if (!empty($cfg['test_clock_override']) && self::isValidDate($cfg['test_clock_override'])) {
            return $cfg['test_clock_override'];
        }
        return Yii::app()->db->createCommand('SELECT open_business_date FROM hotel_business_state WHERE id=1')->queryScalar();
    }

    /**
     * 当前操作时间戳（酒店本地时间 Asia/Shanghai）
     */
    public static function now()
    {
        if (PHP_SAPI === 'cli' && defined('HOTEL_SHOWCASE')) {
            return Yii::app()->db->createCommand('SELECT NOW()')->queryScalar();
        }
        return date('Y-m-d H:i:s');
    }
}
