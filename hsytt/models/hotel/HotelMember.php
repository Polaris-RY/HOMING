<?php
class HotelMember extends HotelBaseModel
{
    const STATUS_ACTIVE = 'active';
    const STATUS_DISABLED = 'disabled';

    public static function model($className = __CLASS__)
    {
        return parent::model($className);
    }

    public function tableName()
    {
        return 'members';
    }

    public function rules()
    {
        return array(
            array('member_no, name, phone, level_code, discount_rate, status, created_by, updated_by', 'required'),
            array('member_no', 'length', 'max' => 32),
            array('name', 'length', 'max' => 50),
            array('phone', 'length', 'max' => 30),
            array('remark', 'length', 'max' => 500),
            array('level_code', 'in', 'range' => array('normal', 'silver', 'gold')),
            array('discount_rate', 'numerical', 'min' => 0.0001, 'max' => 1.0000),
            array('status', 'in', 'range' => array(self::STATUS_ACTIVE, self::STATUS_DISABLED)),
            array('member_no, phone', 'unique'),
        );
    }

    public function attributeLabels()
    {
        return array(
            'member_no' => '会员编号',
            'name' => '会员姓名',
            'phone' => '联系电话',
            'level_code' => '会员等级',
            'discount_rate' => '折扣率',
            'status' => '状态',
            'remark' => '备注',
        );
    }
}
