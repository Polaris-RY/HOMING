<?php
/**
 * 酒店敏感证件加密、HMAC 哈希与脱敏工具
 */
class HotelCrypto
{
    private static function keys()
    {
        $sec = Yii::app()->params['hotel']['security'];
        return array(
            hash('sha256', (string)$sec['crypto_key'], true),
            (string)$sec['hmac_key'],
        );
    }

    /**
     * 规范化证件号用于唯一索引与精确检索
     */
    public static function normalizeDocument($docType, $docNo)
    {
        $clean = strtoupper(preg_replace('/\s+/', '', trim((string)$docNo)));
        return trim((string)$docType) . ':' . $clean;
    }

    /**
     * 生成带密钥 HMAC-SHA256 哈希
     */
    public static function hashDocument($docType, $docNo)
    {
        list(, $hmacKey) = self::keys();
        return hash_hmac('sha256', self::normalizeDocument($docType, $docNo), $hmacKey);
    }

    /**
     * 使用 AES-256-GCM 认证加密证件号码
     */
    public static function encryptDocument($docNo)
    {
        list($key, ) = self::keys();
        $plain = trim((string)$docNo);
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new HotelException('证件加密失败', 500);
        }
        return base64_encode($iv . $tag . $cipher);
    }

    /**
     * 解密证件号码（仅高权限核对时使用）
     */
    public static function decryptDocument($encoded)
    {
        list($key, ) = self::keys();
        $raw = base64_decode((string)$encoded, true);
        if ($raw === false || strlen($raw) < 28) {
            return '';
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        return $plain === false ? '' : $plain;
    }

    /**
     * 脱敏证件号
     */
    public static function maskDocument($docNo)
    {
        $s = trim((string)$docNo);
        $len = mb_strlen($s, 'UTF-8');
        if ($len <= 4) {
            return str_repeat('*', $len);
        }
        if ($len <= 8) {
            return mb_substr($s, 0, 2, 'UTF-8') . str_repeat('*', $len - 4) . mb_substr($s, -2, 2, 'UTF-8');
        }
        return mb_substr($s, 0, 4, 'UTF-8') . str_repeat('*', $len - 8) . mb_substr($s, -4, 4, 'UTF-8');
    }

    /**
     * 脱敏手机号
     */
    public static function maskPhone($phone)
    {
        $s = trim((string)$phone);
        if (strlen($s) < 7) {
            return $s;
        }
        return substr($s, 0, 3) . '****' . substr($s, -4);
    }
}
