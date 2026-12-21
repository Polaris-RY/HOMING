<?php
class HotelBill extends HotelBaseModel
{
    const STATUS_DRAFT = 'draft';
    const STATUS_SETTLED = 'settled';

    public static function model($className = __CLASS__)
    {
        return parent::model($className);
    }

    public function tableName()
    {
        return 'bills';
    }

    public function relations()
    {
        return array(
            'order' => array(self::BELONGS_TO, 'HotelOrder', 'order_id'),
            'preparer' => array(self::BELONGS_TO, 'HotelUser', 'prepared_by'),
            'settler' => array(self::BELONGS_TO, 'HotelUser', 'settled_by'),
        );
    }

    public function rules()
    {
        return array(
            array('bill_no, order_id, status, original_total, discount_total, receivable_total, receipt_total, refund_total, net_received_total, prepared_by', 'required'),
            array('status', 'in', 'range' => array(self::STATUS_DRAFT, self::STATUS_SETTLED)),
            array('bill_no, order_id', 'unique'),
            array('settled_by, settled_at, settle_request_key, remark', 'safe'),
        );
    }
}
