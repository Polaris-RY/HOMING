<?php
class HotelRoom extends HotelBaseModel
{
    const STATUS_VACANT = 'vacant';
    const STATUS_OCCUPIED = 'occupied';
    const STATUS_CLEANING = 'cleaning';
    const STATUS_MAINTENANCE = 'maintenance';

    // 主房态供库存、入住及夜审使用；员工端在此基础上区分清洁情况。
    const PMS_LABELS = [
        'VC'=>'空净', 'VD'=>'空房待清洁', 'OC'=>'在住净', 'OD'=>'在住待清洁',
        'OO'=>'维修停用', 'OS'=>'停用',
    ];

    public static function shortType($code,$name)
    {
        return ['STD'=>'标双','SOLO'=>'单床','KING'=>'标大','FAMILY'=>'亲子','SUITE'=>'双卧',
            'DLX'=>'豪大','BIZKING'=>'商大','BIZTWIN'=>'商双','ECON'=>'特惠','EXEC'=>'行政套','SUPERKING'=>'超大'][$code] ?? mb_substr($name,0,4);
    }

    public static function pmsCode($room)
    {
        if (!$room['is_enabled']) { return 'OS'; }
        $dirty = $room['care_status'] === 'dirty';
        return match ($room['current_status']) {
            self::STATUS_OCCUPIED => $dirty ? 'OD' : 'OC',
            self::STATUS_MAINTENANCE => 'OO',
            self::STATUS_CLEANING => 'VD',
            self::STATUS_VACANT => $dirty ? 'VD' : 'VC',
        };
    }

    public function getPmsLabel()
    {
        $code = self::pmsCode($this);
        $checked = $code === 'VC' && $this->care_status === 'inspected';
        return $code.($checked ? ' · OK' : '');
    }

    public static function model($className = __CLASS__)
    {
        return parent::model($className);
    }

    public function tableName()
    {
        return 'rooms';
    }

    public function relations()
    {
        return array(
            'roomType' => array(self::BELONGS_TO, 'HotelRoomType', 'room_type_id'),
        );
    }

    public function rules()
    {
        return array(
            array('room_no, room_type_id, current_status, is_enabled, updated_by', 'required'),
            array('room_no, floor', 'length', 'max' => 20),
            array('remark', 'length', 'max' => 500),
            array('is_enabled', 'in', 'range' => array(0, 1, '0', '1')),
            array('care_status', 'in', 'range' => ['clean','dirty','inspected']),
            array('current_status', 'in', 'range' => array(
                self::STATUS_VACANT,
                self::STATUS_OCCUPIED,
                self::STATUS_CLEANING,
                self::STATUS_MAINTENANCE,
            )),
            array('room_no', 'unique'),
        );
    }

    public function attributeLabels()
    {
        return array(
            'room_no' => '房号',
            'room_type_id' => '所属房型',
            'floor' => '楼层',
            'current_status' => '当前房态',
            'care_status' => '房务清洁状态',
            'is_enabled' => '是否启用',
            'remark' => '备注',
        );
    }

    public static function statusLabels()
    {
        return array(
            self::STATUS_VACANT => '空净',
            self::STATUS_OCCUPIED => '在住',
            self::STATUS_CLEANING => '待清洁',
            self::STATUS_MAINTENANCE => '维修',
        );
    }
}
