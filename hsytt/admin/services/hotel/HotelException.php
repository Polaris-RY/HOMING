<?php
/**
 * 酒店业务异常（携带 HTTP 状态码、字段错误与可选幂等重放载荷）
 */
class HotelException extends RuntimeException
{
    public $httpStatus = 422;
    public $fieldErrors = array();
    public $idempotentData = null;

    public function __construct($message, $httpStatus = 422, $fieldErrors = array(), $idempotentData = null)
    {
        parent::__construct($message, (int)$httpStatus);
        $this->httpStatus = (int)$httpStatus;
        $this->fieldErrors = is_array($fieldErrors) ? $fieldErrors : array();
        $this->idempotentData = $idempotentData;
    }
}
