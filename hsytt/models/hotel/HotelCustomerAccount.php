<?php
class HotelCustomerAccount extends HotelBaseModel
{
    const STATUS_ACTIVE = 'active';
    const STATUS_DISABLED = 'disabled';

    public static function model($className = __CLASS__)
    {
        return parent::model($className);
    }

    public function tableName()
    {
        return 'customer_accounts';
    }

    public function relations()
    {
        return array(
            'member' => array(self::BELONGS_TO, 'HotelMember', 'member_id'),
            'guestProfile' => array(self::BELONGS_TO, 'HotelGuestProfile', 'guest_profile_id'),
        );
    }

    public function rules()
    {
        return array(
            array('username, password_hash, display_name, phone, status', 'required'),
            array('username, display_name', 'length', 'max' => 50),
            array('phone', 'length', 'max' => 30),
            array('status', 'in', 'range' => array(self::STATUS_ACTIVE, self::STATUS_DISABLED)),
            array('username, phone', 'unique'),
            array('member_id, guest_profile_id, last_login_at', 'safe'),
        );
    }
}
