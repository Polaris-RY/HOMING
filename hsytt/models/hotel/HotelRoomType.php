<?php
class HotelRoomType extends HotelBaseModel
{
    const STATUS_ACTIVE = 'active';
    const STATUS_DISABLED = 'disabled';

    public static function model($className = __CLASS__)
    {
        return parent::model($className);
    }

    public function tableName()
    {
        return 'room_types';
    }

    public function relations()
    {
        return array(
            'rooms' => array(self::HAS_MANY, 'HotelRoom', 'room_type_id'),
        );
    }

    public function rules()
    {
        return array(
            array('type_code, type_name, max_guests, base_price, default_deposit, status, updated_by', 'required'),
            array('type_code', 'length', 'max' => 30),
            array('type_name', 'length', 'max' => 50),
            array('bed_description', 'length', 'max' => 100),
            array('description', 'length', 'max' => 500),
            array('max_guests', 'numerical', 'integerOnly' => true, 'min' => 1, 'max' => 20),
            array('base_price, default_deposit', 'numerical', 'min' => 0),
            array('status', 'in', 'range' => array(self::STATUS_ACTIVE, self::STATUS_DISABLED)),
            array('type_code', 'unique'),
        );
    }

    public function attributeLabels()
    {
        return array(
            'type_code' => '房型编码',
            'type_name' => '房型名称',
            'bed_description' => '床型描述',
            'max_guests' => '最大入住人数',
            'base_price' => '标准每晚原价',
            'default_deposit' => '建议押金',
            'description' => '房型说明',
            'status' => '状态',
        );
    }
}
