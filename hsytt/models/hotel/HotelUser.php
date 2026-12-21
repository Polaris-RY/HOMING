<?php
class HotelUser extends HotelBaseModel
{
    const ROLE_ADMIN = 'admin';
    const ROLE_RECEPTION = 'reception';
    const ROLE_HOUSEKEEPING = 'housekeeping';
    const ROLE_MANAGER = 'manager';

    const STATUS_ACTIVE = 'active';
    const STATUS_DISABLED = 'disabled';

    public static function model($className = __CLASS__)
    {
        return parent::model($className);
    }

    public function tableName()
    {
        return 'users';
    }

    public function rules()
    {
        return array(
            array('username, password_hash, real_name, role, status', 'required'),
            array('username, real_name', 'length', 'max' => 50),
            array('phone', 'length', 'max' => 30),
            array('role', 'in', 'range' => array(self::ROLE_ADMIN, self::ROLE_RECEPTION, self::ROLE_HOUSEKEEPING, self::ROLE_MANAGER)),
            array('status', 'in', 'range' => array(self::STATUS_ACTIVE, self::STATUS_DISABLED)),
            array('username', 'unique'),
            array('last_login_at, created_by', 'safe'),
        );
    }

    public function attributeLabels()
    {
        return array(
            'id' => 'ID',
            'username' => '登录账号',
            'real_name' => '员工姓名',
            'role' => '员工角色',
            'phone' => '联系电话',
            'status' => '账号状态',
            'last_login_at' => '最近登录',
        );
    }

    public static function roleLabels()
    {
        return array(
            self::ROLE_ADMIN => '系统管理员',
            self::ROLE_RECEPTION => '前台接待',
            self::ROLE_HOUSEKEEPING => '客房部',
            self::ROLE_MANAGER => '值班经理',
        );
    }
}
