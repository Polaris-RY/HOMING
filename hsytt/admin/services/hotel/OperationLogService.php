<?php
/**
 * 业务操作日志服务（自动脱敏；成功日志随业务事务提交，失败日志在回滚后独立记录）
 */
class OperationLogService
{
    private static $sensitiveKeys = array(
        'password', 'password_hash', 'new_password', 'document_no',
        'document_no_encrypted', 'document_no_hash', 'csrf_token',
    );

    /**
     * 在当前事务中记录成功日志
     */
    public static function recordSuccess($module, $action, $targetType, $targetId, $before = null, $after = null, $description = '')
    {
        self::writeRow('success', $module, $action, $targetType, $targetId, $before, $after, $description);
    }

    /**
     * 回滚后独立写入失败日志（使用独立 PDO 避免受外部事务状态影响）
     */
    public static function recordFailure($module, $action, $targetType, $targetId, $description = '', $before = null)
    {
        try {
            $log = self::buildModel('failed', $module, $action, $targetType, $targetId, $before, null, $description);
            $log->save(false);
        } catch (Exception $e) {
            Yii::log('OperationLog failure write error: ' . $e->getMessage(), CLogger::LEVEL_ERROR);
        }
    }

    private static function writeRow($result, $module, $action, $targetType, $targetId, $before, $after, $description)
    {
        $log = self::buildModel($result, $module, $action, $targetType, $targetId, $before, $after, $description);
        if (!$log->save()) {
            throw new HotelException('操作日志写入失败: ' . $log->getFirstErrorMessage(), 500);
        }
    }

    private static function buildModel($result, $module, $action, $targetType, $targetId, $before, $after, $description)
    {
        $staff = HotelAuth::currentStaff(false);
        $customer = HotelAuth::currentCustomer(false);
        $operatorId = $staff ? (int)$staff->id : null;
        $operatorName = $staff ? $staff->real_name : ($customer ? ('客户:' . $customer->display_name) : 'SYSTEM');

        $log = new HotelOperationLog();
        $log->operator_id = $operatorId;
        $log->operator_name = mb_substr($operatorName, 0, 50, 'UTF-8');
        $log->module = $module;
        $log->action = $action;
        $log->target_type = $targetType;
        $log->target_id = $targetId !== null ? (int)$targetId : null;
        $log->request_id = HotelAuth::currentRequestId();
        $log->result = $result;
        $log->before_data = $before !== null ? json_encode(self::scrub($before), JSON_UNESCAPED_UNICODE) : null;
        $log->after_data = $after !== null ? json_encode(self::scrub($after), JSON_UNESCAPED_UNICODE) : null;
        $log->description = mb_substr((string)$description, 0, 1000, 'UTF-8');
        $log->ip_address = isset($_SERVER['REMOTE_ADDR']) ? substr($_SERVER['REMOTE_ADDR'], 0, 45) : null;
        return $log;
    }

    /**
     * 递归脱敏敏感字段
     */
    public static function scrub($data)
    {
        if (!is_array($data)) {
            return $data;
        }
        $clean = array();
        foreach ($data as $k => $v) {
            if (in_array(strtolower((string)$k), self::$sensitiveKeys, true)) {
                $clean[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $clean[$k] = self::scrub($v);
            } else {
                $clean[$k] = $v;
            }
        }
        return $clean;
    }
}
