<?php
/**
 * 酒店集中认证、CSRF 与岗位权限控制（严格隔离员工后台与客户在线端）
 */
class HotelAuth
{
    const SESSION_STAFF_ID = 'hotel_staff_id';
    const SESSION_CUSTOMER_ID = 'hotel_customer_id';
    const SESSION_CSRF = 'hotel_csrf_token';

    private static $requestId = null;

    /**
     * 员工操作权限，菜单和控制器共用。
     */
    private static $permissions = array(
        'dashboard.view'       => ['reception','manager'],
        'room_status.view'     => ['reception','housekeeping','manager'],
        'room_status.maintain' => ['housekeeping'],
        'settings.view'        => ['admin','marketing','manager'],
        'rooms.write'          => ['marketing'],
        'rates.view'           => ['marketing','manager','reception'],
        'rates.adjust'         => ['reception'],
        'rates.policy'         => ['marketing'],
        'shift.view'           => ['reception','manager'],
        'shift.write'          => ['reception'],
        'admin.manage'         => array('admin'),
        'member.view'          => ['marketing','manager'],
        'member.create_edit'   => ['marketing'],
        'member.discount'      => ['marketing'],
        'reservation.view'     => array('reception', 'manager'),
        'reservation.write'    => array('reception'),
        'stay.view'            => array('reception', 'manager'),
        'stay.write'           => array('reception'),
        'profile.view'         => ['marketing','manager'],
        'profile.write'        => ['marketing'],
        'guest.decrypt_doc'    => ['reception'],
        'service.view'         => ['housekeeping','manager'],
        'service.create'       => ['housekeeping'],
        'service.handle'       => ['housekeeping'],
        'service.cancel'       => ['housekeeping'],
        'service.lost'         => ['housekeeping'],
        'billing.view'         => array('reception', 'manager'),
        'billing.write'        => [], // 收费由完成送餐的工单入账，不开放自由录入、冲销
        'payment.write'        => array('reception'),
        'checkout.write'       => array('reception'),
        'night_audit.view'     => array('manager'),
        'night_audit.run'      => array('manager'),
        'report.view'          => array('manager', 'reception'),
        'report.full'          => array('manager'),
        'report.export'        => ['manager','reception'],
        'log.view'             => array('admin', 'manager'),
    );

    public static function currentRequestId()
    {
        if (self::$requestId === null) {
            self::$requestId = HotelCodeGenerator::requestId();
        }
        return self::$requestId;
    }

    public static function csrfToken()
    {
        if (empty($_SESSION[self::SESSION_CSRF])) {
            $_SESSION[self::SESSION_CSRF] = bin2hex(random_bytes(24));
        }
        return $_SESSION[self::SESSION_CSRF];
    }

    public static function verifyCsrf($token)
    {
        $expected = isset($_SESSION[self::SESSION_CSRF]) ? $_SESSION[self::SESSION_CSRF] : '';
        return $expected !== '' && is_string($token) && hash_equals($expected, $token);
    }

    /**
     * 获取当前启用中的员工（每次从数据库复核状态，确保停用账号立即失效）
     */
    public static function currentStaff($clearIfInvalid = true)
    {
        $id = isset($_SESSION[self::SESSION_STAFF_ID]) ? (int)$_SESSION[self::SESSION_STAFF_ID] : 0;
        if ($id <= 0) {
            return null;
        }
        $user = HotelUser::model()->findByPk($id);
        if (!$user || $user->status !== HotelUser::STATUS_ACTIVE) {
            if ($clearIfInvalid) {
                unset($_SESSION[self::SESSION_STAFF_ID]);
            }
            return null;
        }
        return $user;
    }

    /**
     * 员工登录校验
     */
    public static function loginStaff($username, $password)
    {
        $uname = strtolower(trim((string)$username));
        $user = HotelUser::model()->find('username=:u', array(':u' => $uname));
        if (!$user || !password_verify((string)$password, $user->password_hash)) {
            throw new HotelException('账号或密码错误', 401);
        }
        if ($user->status !== HotelUser::STATUS_ACTIVE) {
            throw new HotelException('该员工账号已停用，禁止登录', 403);
        }
        session_regenerate_id(true);
        $_SESSION[self::SESSION_STAFF_ID] = (int)$user->id;
        $user->last_login_at = HotelDate::now();
        $user->save(false);
        return $user;
    }

    public static function logoutStaff()
    {
        unset($_SESSION[self::SESSION_STAFF_ID]);
    }

    public static function can($permission, $user = null)
    {
        $u = $user ?: self::currentStaff();
        if (!$u) {
            return false;
        }
        if (!isset(self::$permissions[$permission])) {
            return false;
        }
        return in_array($u->role, self::$permissions[$permission], true);
    }

    public static function requirePermission($permission)
    {
        $u = self::currentStaff();
        if (!$u) {
            throw new HotelException('请先登录员工系统', 401);
        }
        if (!self::can($permission, $u)) {
            throw new HotelException('当前角色无权执行此操作', 403);
        }
        return $u;
    }

    /**
     * 客户在线端会话（与员工后台严格隔离）
     */
    public static function currentCustomer($clearIfInvalid = true)
    {
        $id = isset($_SESSION[self::SESSION_CUSTOMER_ID]) ? (int)$_SESSION[self::SESSION_CUSTOMER_ID] : 0;
        if ($id <= 0) {
            return null;
        }
        $acc = HotelCustomerAccount::model()->findByPk($id);
        if (!$acc || $acc->status !== HotelCustomerAccount::STATUS_ACTIVE) {
            if ($clearIfInvalid) {
                unset($_SESSION[self::SESSION_CUSTOMER_ID]);
            }
            return null;
        }
        return $acc;
    }

    public static function loginCustomer($username, $password)
    {
        $uname = strtolower(trim((string)$username));
        $acc = HotelCustomerAccount::model()->find('username=:u OR phone=:p', array(':u' => $uname, ':p' => trim((string)$username)));
        if (!$acc || !password_verify((string)$password, $acc->password_hash)) {
            throw new HotelException('客户账号或密码错误', 401);
        }
        if ($acc->status !== HotelCustomerAccount::STATUS_ACTIVE) {
            throw new HotelException('客户账号已停用', 403);
        }
        session_regenerate_id(true);
        $_SESSION[self::SESSION_CUSTOMER_ID] = (int)$acc->id;
        $acc->last_login_at = HotelDate::now();
        $acc->save(false);
        return $acc;
    }

    public static function logoutCustomer()
    {
        unset($_SESSION[self::SESSION_CUSTOMER_ID]);
    }
}
