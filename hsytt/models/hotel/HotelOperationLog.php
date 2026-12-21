<?php
class HotelOperationLog extends HotelBaseModel
{
    public static function model($className = __CLASS__)
    {
        return parent::model($className);
    }

    public function tableName()
    {
        return 'operation_logs';
    }

    public function rules()
    {
        return array(
            array('operator_name, module, action, target_type, request_id, result', 'required'),
            array('result', 'in', 'range' => array('success', 'failed')),
            array('operator_id, target_id, before_data, after_data, description, ip_address', 'safe'),
        );
    }
}
