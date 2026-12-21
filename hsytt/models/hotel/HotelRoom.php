<?php
class HotelRoom extends HotelBaseModel
{
    const STATUS_VACANT = 'vacant';
    const STATUS_OCCUPIED = 'occupied';
    const STATUS_CLEANING = 'cleaning';
    const STATUS_MAINTENANCE = 'maintenance';

    public static function model($className = __CLASS__)
    {
        return parent::model($className);
    }

    public function tableName()
    {
        return 'rooms';
    }

    public function relations()
    {
        return array(
            'roomType' => array(self::BELONGS_TO, 'HotelRoomType', 'room_type_id'),
        );
    }

    public function rules()
    {
        return array(
            array('room_no, room_type_id, current_status, is_enabled, updated_by', 'required'),
            array('room_no, floor', 'length', 'max' => 20),
            array('remark', 'length', 'max' => 500),
            array('is_enabled', 'in', 'range' => array(0, 1, '0', '1')),
            array('current_status', 'in', 'range' => array(
                self::STATUS_VACANT,
                self::STATUS_OCCUPIED,
                self::STATUS_CLEANING,
                self::STATUS_MAINTENANCE,
            )),
            array('room_no', 'unique'),
        );
    }

    public function attributeLabels()
    {
        return array(
            'room_no' => '房号',
            'room_type_id' => '所属房型',
            'floor' => '楼层',
            'current_status' => '当前房态',
            'is_enabled' => '是否启用',
            'remark' => '备注',
        );
    }

    public static function statusLabels()
    {
        return array(
            self::STATUS_VACANT => '空净',
            self::STATUS_OCCUPIED => '在住',
            self::STATUS_CLEANING => '待清洁',
            self::STATUS_MAINTENANCE => '维修',
        );
    }
}
