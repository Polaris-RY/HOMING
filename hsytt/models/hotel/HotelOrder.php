<?php
class HotelOrder extends HotelBaseModel
{
    const TYPE_INDIVIDUAL = 'individual';
    const TYPE_GROUP = 'group';

    const STATUS_RESERVED = 'reserved';
    const STATUS_CHECKED_IN = 'checked_in';
    const STATUS_CHECKED_OUT = 'checked_out';
    const STATUS_CANCELLED = 'cancelled';

    const SOURCE_FRONTDESK = 'frontdesk';
    const SOURCE_PHONE = 'phone';
    const SOURCE_ONLINE = 'online';

    public static function model($className = __CLASS__)
    {
        return parent::model($className);
    }

    public function tableName()
    {
        return 'orders';
    }

    public function relations()
    {
        return array(
            'member' => array(self::BELONGS_TO, 'HotelMember', 'member_id'),
            'customerAccount' => array(self::BELONGS_TO, 'HotelCustomerAccount', 'customer_account_id'),
            'butler' => array(self::BELONGS_TO, 'HotelUser', 'butler_id'),
            'segments' => array(self::HAS_MANY, 'HotelOrderRoom', 'order_id', 'order' => 'segments.id ASC'),
            'expenses' => array(self::HAS_MANY, 'HotelExpenseItem', 'order_id', 'order' => 'expenses.id ASC'),
            'payments' => array(self::HAS_MANY, 'HotelPayment', 'order_id', 'order' => 'payments.id ASC'),
            'bill' => array(self::HAS_ONE, 'HotelBill', 'order_id'),
        );
    }

    public function rules()
    {
        return array(
            array('order_no, request_key, order_type, contact_name, contact_phone, discount_rate, planned_checkin_date, planned_checkout_date, status, source', 'required'),
            array('order_no', 'length', 'max' => 32),
            array('request_key', 'length', 'max' => 64),
            array('group_name', 'length', 'max' => 100),
            array('contact_name', 'length', 'max' => 50),
            array('contact_phone', 'length', 'max' => 30),
            array('expected_arrival_time', 'length', 'max' => 10),
            array('cancel_reason, remark', 'length', 'max' => 500),
            array('order_type', 'in', 'range' => array(self::TYPE_INDIVIDUAL, self::TYPE_GROUP)),
            array('status', 'in', 'range' => array(self::STATUS_RESERVED, self::STATUS_CHECKED_IN, self::STATUS_CHECKED_OUT, self::STATUS_CANCELLED)),
            array('source', 'in', 'range' => array(self::SOURCE_FRONTDESK, self::SOURCE_PHONE, self::SOURCE_ONLINE)),
            array('order_no, request_key', 'unique'),
            array('member_id, member_level_snapshot, customer_account_id, butler_id, actual_checkin_at, actual_checkout_at, cancelled_at, created_by, updated_by', 'safe'),
        );
    }

    public static function statusLabels()
    {
        return array(
            self::STATUS_RESERVED => '已预订',
            self::STATUS_CHECKED_IN => '在住中',
            self::STATUS_CHECKED_OUT => '已退房',
            self::STATUS_CANCELLED => '已取消',
        );
    }
}
