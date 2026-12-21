<?php
/**
 * 服务端唯一业务编号生成器（不使用 MAX+1）
 */
class HotelCodeGenerator
{
    public static function nextCode($prefix)
    {
        $stamp = date('ymdHis');
        $rand = strtoupper(bin2hex(random_bytes(3)));
        return sprintf('%s-%s-%s', strtoupper($prefix), $stamp, $rand);
    }

    public static function requestId()
    {
        return 'REQ-' . date('ymdHis') . '-' . bin2hex(random_bytes(4));
    }
}
