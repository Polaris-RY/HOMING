<?php
class HotelGuest extends HotelBaseModel
{
    public static function model($className = __CLASS__)
    {
        return parent::model($className);
    }

    public function tableName()
    {
        return 'guests';
    }

    public function relations()
    {
        return array(
            'orderRoom' => array(self::BELONGS_TO, 'HotelOrderRoom', 'order_room_id'),
            'guestProfile' => array(self::BELONGS_TO, 'HotelGuestProfile', 'guest_profile_id'),
        );
    }

    public function rules()
    {
        return array(
            array('order_room_id, name, document_type, document_no_encrypted, document_no_hash, document_no_masked, is_primary, checkin_at, created_by', 'required'),
            array('name, document_no_masked', 'length', 'max' => 50),
            array('document_type', 'in', 'range' => array('id_card', 'passport', 'other')),
            array('phone', 'length', 'max' => 30),
            array('is_primary', 'in', 'range' => array(0, 1, '0', '1')),
            array('checkout_at, previous_guest_id, guest_profile_id', 'safe'),
        );
    }
}
