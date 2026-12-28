<?php
class HotelServiceRecord extends HotelBaseModel
{
    const TYPE_CLEANING = 'cleaning';
    const TYPE_MAINTENANCE = 'maintenance';
    const TYPE_MEAL = 'meal';
    const TYPE_CELEBRATION = 'celebration';
    const TYPE_COMPLAINT = 'complaint';

    const SCENE_IN_STAY = 'in_stay';
    const SCENE_CHECKOUT_CLEANING = 'checkout_cleaning';
    const SCENE_VACANT_ROOM = 'vacant_room';

    const STATUS_PENDING = 'pending';
    const STATUS_PROCESSING = 'processing';
    const STATUS_COMPLETED = 'completed';
    const STATUS_CANCELLED = 'cancelled';

    public static function model($className = __CLASS__)
    {
        return parent::model($className);
    }

    public function tableName()
    {
        return 'service_records';
    }

    public function relations()
    {
        return array(
            'room' => array(self::BELONGS_TO, 'HotelRoom', 'room_id'),
            'orderRoom' => array(self::BELONGS_TO, 'HotelOrderRoom', 'order_room_id'),
            'assignee' => array(self::BELONGS_TO, 'HotelUser', 'assigned_to'),
            'requester' => array(self::BELONGS_TO, 'HotelUser', 'requested_by'),
            'handler' => array(self::BELONGS_TO, 'HotelUser', 'handled_by'),
        );
    }

    public function rules()
    {
        return array(
            array('service_no, request_key, service_type, service_scene, description, priority, status', 'required'),
            array('service_type', 'in', 'range' => array(self::TYPE_CLEANING, self::TYPE_MAINTENANCE, self::TYPE_MEAL, self::TYPE_CELEBRATION, self::TYPE_COMPLAINT)),
            array('service_scene', 'in', 'range' => array(self::SCENE_IN_STAY, self::SCENE_CHECKOUT_CLEANING, self::SCENE_VACANT_ROOM)),
            array('priority', 'in', 'range' => array('normal', 'urgent')),
            array('status', 'in', 'range' => array(self::STATUS_PENDING, self::STATUS_PROCESSING, self::STATUS_COMPLETED, self::STATUS_CANCELLED)),
            array('scheduled_time', 'length', 'max' => 20),
            array('description, result_note', 'length', 'max' => 1000),
            array('service_no, request_key', 'unique'),
            array('room_id, order_room_id, assigned_to, started_at, completed_at, cancelled_at, handled_by, complaint_type, problem_location, photo_path, requested_customer_id, customer_visible', 'safe'),
        );
    }

    public static function typeLabels()
    {
        return array(
            self::TYPE_CLEANING => '客房清扫',
            self::TYPE_MAINTENANCE => '工程维修',
            self::TYPE_MEAL => '送餐服务',
            self::TYPE_CELEBRATION => '礼遇布置',
            self::TYPE_COMPLAINT => '客户投诉',
        );
    }

    public static function statusLabels()
    {
        return array(
            self::STATUS_PENDING => '待处理',
            self::STATUS_PROCESSING => '处理中',
            self::STATUS_COMPLETED => '已完成',
            self::STATUS_CANCELLED => '已取消',
        );
    }
}
