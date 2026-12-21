<?php
class HotelNightAudit extends HotelBaseModel
{
    const STATUS_RUNNING = 'running';
    const STATUS_COMPLETED = 'completed';
    const STATUS_FAILED = 'failed';

    public static function model($className = __CLASS__)
    {
        return parent::model($className);
    }

    public function tableName()
    {
        return 'night_audits';
    }

    public function relations()
    {
        return array(
            'operator' => array(self::BELONGS_TO, 'HotelUser', 'operator_id'),
        );
    }

    public function rules()
    {
        return array(
            array('audit_no, business_date, status, attempt_count, started_at, operator_id', 'required'),
            array('status', 'in', 'range' => array(self::STATUS_RUNNING, self::STATUS_COMPLETED, self::STATUS_FAILED)),
            array('audit_no, business_date', 'unique'),
            array('finished_at, generated_count, generated_original_total, generated_receivable_total, error_message, remark', 'safe'),
        );
    }
}
