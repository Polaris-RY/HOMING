<?php
/** 单酒店写事务串行化：锁顺序统一，库存复核和夜审关闭日不会相互穿插。 */
class HotelTransaction
{
    public static function begin()
    {
        $tx = Yii::app()->db->beginTransaction();
        try {
            $state = Yii::app()->db->createCommand(
                'SELECT id FROM hotel_business_state WHERE id=1 FOR UPDATE')->queryScalar();
            if (!$state) { throw new HotelException('请先执行数据库升级', 503); }
            return $tx;
        } catch (Exception $e) {
            $tx->rollback();
            throw $e;
        }
    }
}
