<?php
class HotelOrderRoom extends HotelBaseModel
{
    const REASON_INITIAL = 'initial';
    const REASON_ROOM_CHANGE = 'room_change';
    const REASON_EXTENSION = 'extension';

    const STATUS_RESERVED = 'reserved';
    const STATUS_ACTIVE = 'active';
    const STATUS_ENDED = 'ended';
    const STATUS_CANCELLED = 'cancelled';

    public static function model($className = __CLASS__)
    {
        return parent::model($className);
    }

    public function tableName()
    {
        return 'order_rooms';
    }

    public function relations()
    {
        return array(
            'order' => array(self::BELONGS_TO, 'HotelOrder', 'order_id'),
            'room' => array(self::BELONGS_TO, 'HotelRoom', 'room_id'),
            'roomType' => array(self::BELONGS_TO, 'HotelRoomType', 'room_type_id'),
            'guests' => array(self::HAS_MANY, 'HotelGuest', 'order_room_id', 'order' => 'guests.is_primary DESC, guests.id ASC'),
            'previousSegment' => array(self::BELONGS_TO, 'HotelOrderRoom', 'previous_segment_id'),
        );
    }

    public function rules()
    {
        return array(
            array('order_id, room_type_id, room_type_name_snapshot, max_guests_snapshot, segment_reason, planned_start_date, planned_end_date, nightly_rate, discount_rate, status', 'required'),
            array('segment_reason', 'in', 'range' => array(self::REASON_INITIAL, self::REASON_ROOM_CHANGE, self::REASON_EXTENSION)),
            array('status', 'in', 'range' => array(self::STATUS_RESERVED, self::STATUS_ACTIVE, self::STATUS_ENDED, self::STATUS_CANCELLED)),
            array('nightly_rate', 'numerical', 'min' => 0),
            array('previous_segment_id, actual_checkin_at, actual_checkout_at, change_reason, created_by', 'safe'),
        );
    }
}
