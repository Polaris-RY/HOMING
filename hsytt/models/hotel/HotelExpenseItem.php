<?php
class HotelExpenseItem extends HotelBaseModel
{
    const ENTRY_DISCOUNT = 'discount';
    const CAT_ADJUSTMENT = 'adjustment';
    const ENTRY_CHARGE = 'charge';
    const ENTRY_REVERSAL = 'reversal';

    const CAT_ROOM = 'room';
    const CAT_FOOD = 'food';
    const CAT_MISC = 'misc';

    const SRC_MANUAL = 'manual';
    const SRC_NIGHT_AUDIT = 'night_audit';
    const SRC_CHECKOUT = 'checkout';
    const SRC_REVERSAL = 'reversal';

    public static function model($className = __CLASS__)
    {
        return parent::model($className);
    }

    public function tableName()
    {
        return 'expense_items';
    }

    public function relations()
    {
        return array(
            'order' => array(self::BELONGS_TO, 'HotelOrder', 'order_id'),
            'orderRoom' => array(self::BELONGS_TO, 'HotelOrderRoom', 'order_room_id'),
            'serviceRecord' => array(self::BELONGS_TO, 'HotelServiceRecord', 'service_record_id'),
        );
    }

    public function rules()
    {
        return array(
            array('expense_no, request_key, order_id, entry_type, category, item_name, business_date, service_date, quantity, unit_price, original_amount, discount_rate, discount_amount, receivable_amount, source, created_by', 'required'),
            array('entry_type', 'in', 'range' => array(self::ENTRY_CHARGE, self::ENTRY_REVERSAL, self::ENTRY_DISCOUNT)),
            array('category', 'in', 'range' => array(self::CAT_ROOM, self::CAT_FOOD, self::CAT_MISC, self::CAT_ADJUSTMENT)),
            array('source', 'in', 'range' => array(self::SRC_MANUAL, self::SRC_NIGHT_AUDIT, self::SRC_CHECKOUT, self::SRC_REVERSAL)),
            array('expense_no, request_key', 'unique'),
            array('order_room_id, service_record_id, night_audit_id, reversal_of_id, charge_key, remark', 'safe'),
        );
    }

    public static function categoryLabels()
    {
        return array(
            self::CAT_ROOM => '房费',
            self::CAT_FOOD => '餐饮',
            self::CAT_MISC => '杂费',
            self::CAT_ADJUSTMENT => '结账优惠调整',
        );
    }
}
