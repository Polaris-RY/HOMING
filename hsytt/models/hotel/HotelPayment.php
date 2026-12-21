<?php
class HotelPayment extends HotelBaseModel
{
    const DIR_RECEIPT = 'receipt';
    const DIR_REFUND = 'refund';

    const PURPOSE_PREPAYMENT = 'prepayment';
    const PURPOSE_DEPOSIT = 'deposit';
    const PURPOSE_SETTLEMENT = 'settlement';
    const PURPOSE_DEPOSIT_RETURN = 'deposit_return';
    const PURPOSE_CANCELLATION_REFUND = 'cancellation_refund';

    const METHOD_CASH = 'cash';
    const METHOD_BANK_CARD = 'bank_card';
    const METHOD_TRANSFER = 'transfer';

    public static function model($className = __CLASS__)
    {
        return parent::model($className);
    }

    public function tableName()
    {
        return 'payments';
    }

    public function relations()
    {
        return array(
            'order' => array(self::BELONGS_TO, 'HotelOrder', 'order_id'),
            'bill' => array(self::BELONGS_TO, 'HotelBill', 'bill_id'),
            'originalPayment' => array(self::BELONGS_TO, 'HotelPayment', 'original_payment_id'),
            'operator' => array(self::BELONGS_TO, 'HotelUser', 'operator_id'),
        );
    }

    public function rules()
    {
        return array(
            array('payment_no, request_key, order_id, direction, purpose, amount, method, paid_at, operator_id', 'required'),
            array('direction', 'in', 'range' => array(self::DIR_RECEIPT, self::DIR_REFUND)),
            array('purpose', 'in', 'range' => array(self::PURPOSE_PREPAYMENT, self::PURPOSE_DEPOSIT, self::PURPOSE_SETTLEMENT, self::PURPOSE_DEPOSIT_RETURN, self::PURPOSE_CANCELLATION_REFUND)),
            array('method', 'in', 'range' => array(self::METHOD_CASH, self::METHOD_BANK_CARD, self::METHOD_TRANSFER)),
            array('amount', 'numerical', 'min' => 0.01),
            array('payment_no, request_key', 'unique'),
            array('bill_id, external_reference, original_payment_id, remark', 'safe'),
        );
    }

    public static function purposeLabels()
    {
        return array(
            self::PURPOSE_PREPAYMENT => '预订定金/预付',
            self::PURPOSE_DEPOSIT => '入住押金',
            self::PURPOSE_SETTLEMENT => '结账补收',
            self::PURPOSE_DEPOSIT_RETURN => '押金退回',
            self::PURPOSE_CANCELLATION_REFUND => '取消退款',
        );
    }

    public static function methodLabels()
    {
        return array(
            self::METHOD_CASH => '现金',
            self::METHOD_BANK_CARD => '银行卡',
            self::METHOD_TRANSFER => '转账',
        );
    }
}
