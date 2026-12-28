<?php
/** 预订、证件核对和入住登记共用的输入边界。错误消息不包含证件原文。 */
class GuestInput
{
    // GB 11643 的加权因子和余数对应的校验字符。页面复用同一份规则。
    public const ID_WEIGHTS = [7, 9, 10, 5, 8, 4, 2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2];
    public const ID_CHECK = '10X98765432';
    public const PHONE_PATTERN = '\+?(?:[0-9](?: |-)?){6,14}[0-9]';
    public const PHONE_HINT = '联系电话须含 7 至 15 位数字，可带区号、空格或短横线';
    public const ID_REGIONS = [11,12,13,14,15,21,22,23,31,32,33,34,35,36,37,41,42,43,44,45,46,50,51,52,53,54,61,62,63,64,65,71,81,82,83];
    public const DOCUMENTS = [
        'id_card' => ['pattern'=>'[0-9]{17}[0-9Xx]', 'hint'=>'身份证须为 18 位，末位可为 X'],
        'passport' => ['pattern'=>'[A-Za-z0-9]{5,20}', 'hint'=>'护照号须为 5 至 20 位字母或数字'],
        'other' => ['pattern'=>'[\p{L}\p{N}][\p{L}\p{N}()./-]{0,48}[\p{L}\p{N}]', 'hint'=>'其他证件号须为 2 至 50 位，以文字或数字开头和结尾，中间可含 ()./-'],
    ];

    private static function reject($field, $message)
    {
        throw new HotelException($message, 422, [$field=>$message]);
    }

    public static function positiveId($value, $field, $label)
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]*$/D', (string)$value)
            || filter_var($value, FILTER_VALIDATE_INT) === false) {
            self::reject($field, $label . '无效');
        }
        return (int)$value;
    }

    public static function text($value, $field, $label, $max, $required = false)
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || preg_match('/\p{Cc}|\p{Cf}/u', $value)) {
            self::reject($field, $label . '格式不正确');
        }
        $value = trim($value);
        if ($required && !preg_match('/\S/u', $value)) { self::reject($field, '请填写' . $label); }
        if (mb_strlen($value, 'UTF-8') > $max) { self::reject($field, $label . '最多 ' . $max . ' 字'); }
        return $value;
    }

    public static function phone($value, $required = false, $field = 'phone')
    {
        $phone = self::text($value, $field, '联系电话', 30, $required);
        if ($phone === '') { return null; }
        if (!preg_match('~^' . self::PHONE_PATTERN . '$~D', $phone)) {
            self::reject($field, self::PHONE_HINT);
        }
        return $phone;
    }

    /** 以酒店营业日计算已满十八周岁的最晚出生日期；闰日取对应年份的二月末。 */
    public static function adultCutoff($day)
    {
        if (!HotelDate::isValidDate($day)) { throw new HotelException('入住营业日无效', 422); }
        $cutoff = ((int)substr($day,0,4) - 18) . substr($day,4);
        return HotelDate::isValidDate($cutoff) ? $cutoff : substr($cutoff,0,8).'28';
    }

    /** 证件格式与入住资格分别核对。其他证件的出生日期仅用于当次核验。 */
    public static function stayDocument(array $guest, $day)
    {
        $type = $guest['document_type'] ?? null;
        $number = self::document($type, $guest['document_no'] ?? '');
        $birth = $type === 'id_card' ? self::idBirthday($number) : ($guest['birth_date'] ?? '');
        if (!HotelDate::isValidDate($birth) || $birth < '1900-01-01' || $birth > $day) {
            self::reject('birth_date', '请按证件填写有效出生日期');
        }
        if ($birth > self::adultCutoff($day)) {
            self::reject($type === 'id_card' ? 'document_no' : 'birth_date', '本系统仅受理入住营业日已满 18 周岁的住客');
        }
        return $number;
    }

    private static function idBirthday($number)
    {
        return substr($number, 6, 4) . '-' . substr($number, 10, 2) . '-' . substr($number, 12, 2);
    }

    public static function document($type, $value)
    {
        if (!is_string($type) || !isset(self::DOCUMENTS[$type])) {
            self::reject('document_type', '请选择有效的证件类型');
        }
        $number = self::text($value, 'document_no', '证件号码', 50, true);
        $rule = self::DOCUMENTS[$type];
        if (!preg_match('~^' . $rule['pattern'] . '$~uD', $number)) {
            self::reject('document_no', $rule['hint']);
        }
        if ($type !== 'id_card') {
            if (preg_match('/^[0-9]{17}[0-9Xx]$/D', $number)) {
                self::reject('document_type', '居民身份证号码请选择身份证类型');
            }
            return $number;
        }

        $number = strtoupper($number);
        if (!in_array((int)substr($number, 0, 2), self::ID_REGIONS, true)) {
            self::reject('document_no', '身份证地区码无效，请核对前两位');
        }
        $birth = self::idBirthday($number);
        if (!HotelDate::isValidDate($birth) || $birth < '1900-01-01' || $birth > date('Y-m-d')) {
            self::reject('document_no', '身份证出生日期无效或晚于今天');
        }
        if (substr($number, 14, 3) === '000') {
            self::reject('document_no', '身份证顺序码不能为 000');
        }
        $sum = 0;
        foreach (self::ID_WEIGHTS as $i=>$weight) { $sum += (int)$number[$i] * $weight; }
        if ($number[17] !== self::ID_CHECK[$sum % 11]) {
            self::reject('document_no', '身份证校验码不匹配，请核对完整号码');
        }
        return $number;
    }
}
