<?php
class HotelGuestProfile extends HotelBaseModel
{
    public static function model($className = __CLASS__)
    {
        return parent::model($className);
    }

    public function tableName()
    {
        return 'guest_profiles';
    }

    public function rules()
    {
        return array(
            array('profile_no, name, vip_level', 'required'),
            array('profile_no', 'length', 'max' => 32),
            array('name', 'length', 'max' => 50),
            array('salutation, phone', 'length', 'max' => 30),
            array('vip_level', 'in', 'range' => array('normal', 'vip', 'svip')),
            array('pillow_pref, bath_pref, beverage_pref', 'length', 'max' => 100),
            array('diet_pref, room_pref', 'length', 'max' => 200),
            array('history_note', 'length', 'max' => 1000),
            array('document_no_hash, birthday, birthday_amenities_json, created_by, updated_by', 'safe'),
            array('profile_no', 'unique'),
        );
    }

    public function attributeLabels()
    {
        return array(
            'profile_no' => '档案编号',
            'name' => '宾客姓名',
            'salutation' => '尊称',
            'phone' => '联系电话',
            'birthday' => '生日',
            'vip_level' => '贵宾等级',
            'pillow_pref' => '枕头偏好',
            'bath_pref' => '浴缸偏好',
            'beverage_pref' => '饮品偏好',
            'diet_pref' => '饮食禁忌',
            'room_pref' => '客房偏好',
            'history_note' => '回访备注',
        );
    }
}
