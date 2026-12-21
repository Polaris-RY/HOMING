<?php
class LostItemService
{
    private const SOURCE = ' FROM lost_items i JOIN service_records sr ON sr.id=i.service_id
        JOIN order_rooms s ON s.id=sr.order_room_id JOIN orders o ON o.id=s.order_id ';

    public static function register(array $data, $staffId)
    {
        $service = (int)($data['service_id'] ?? 0);
        $key = trim(strval($data['request_key'] ?? ''));
        $item = trim(strval($data['item_name'] ?? ''));
        $place = trim(strval($data['storage_location'] ?? ''));
        if (!$key || strlen($key)>64 || !$item || !$place || max(mb_strlen($item,'UTF-8'),mb_strlen($place,'UTF-8'))>100) {
            throw new HotelException('请填写物品名称和保管位置，各不超过 100 字', 422);
        }
        $db = Yii::app()->db;
        $tx = HotelTransaction::begin();
        try {
            $existing = $db->createCommand('SELECT * FROM lost_items WHERE request_key=:k')->queryRow(true, [':k'=>$key]);
            if ($existing) {
                if ($existing['service_id'] != $service || $existing['item_name'] !== $item || $existing['storage_location'] !== $place || $existing['found_by'] != $staffId) {
                    throw new HotelException('登记请求已使用，请刷新后重试', 409);
                }
                $tx->commit();
                return $existing['id'];
            }
            $valid = $db->createCommand("SELECT sr.id FROM service_records sr
                JOIN order_rooms s ON s.id=sr.order_room_id AND s.room_id=sr.room_id JOIN orders o ON o.id=s.order_id
                WHERE sr.id=:s AND sr.service_scene='checkout_cleaning' AND sr.service_type='cleaning'
                AND sr.status<>'cancelled' AND s.status='ended' AND o.status='checked_out'")
                ->queryScalar([':s'=>$service]);
            if (!$valid) { throw new HotelException('仅可根据已离店订单的清扫工单登记', 409); }
            $db->createCommand()->insert('lost_items', ['service_id'=>$service, 'item_name'=>$item,
                'storage_location'=>$place, 'request_key'=>$key, 'found_by'=>$staffId, 'found_at'=>HotelDate::now()]);
            $id = $db->getLastInsertID();
            OperationLogService::recordSuccess('service','lost_found','lost_items',$id,null,['service_id'=>$service]);
            $tx->commit();
            return $id;
        } catch (Throwable $e) { $tx->rollback(); throw $e; }
    }

    public static function advance($id, $action, $staffId)
    {
        $tx = HotelTransaction::begin();
        try {
            $db = Yii::app()->db;
            $fields = ['contacted_at'=>HotelDate::now()];
            $condition = 'contacted_at IS NULL';
            if ($action === 'return') {
                $fields = ['returned_at'=>HotelDate::now(), 'returned_by'=>$staffId];
                $condition = 'contacted_at IS NOT NULL';
            } elseif ($action !== 'contact') { throw new HotelException('未知操作', 422); }
            if (!$db->createCommand()->update('lost_items', $fields,
                'id=:id AND returned_at IS NULL AND ' . $condition, [':id'=>$id])) {
                throw new HotelException('请按保管、联系、核实归还的顺序办理，刷新查看最新进度', 409);
            }
            OperationLogService::recordSuccess('service','lost_' . $action,'lost_items',$id);
            $tx->commit();
        } catch (Throwable $e) { $tx->rollback(); throw $e; }
    }

    public static function pending()
    {
        return Yii::app()->db->createCommand('SELECT i.id,i.item_name,i.storage_location,i.found_at,i.contacted_at,
            s.room_no_snapshot,o.order_no,o.contact_name,o.contact_phone,o.customer_account_id' . self::SOURCE .
            'WHERE i.returned_at IS NULL ORDER BY i.found_at')->queryAll();
    }

    public static function unread($customerId)
    {
        return (int)Yii::app()->db->createCommand('SELECT COUNT(*)' . self::SOURCE .
            'WHERE o.customer_account_id=:c AND i.read_at IS NULL AND i.returned_at IS NULL')->queryScalar([':c'=>$customerId]);
    }

    public static function notices($customerId)
    {
        $rows = Yii::app()->db->createCommand('SELECT i.id,i.found_at AS created_at,i.read_at,i.returned_at,
            o.id AS order_id,o.order_no' . self::SOURCE . 'WHERE o.customer_account_id=:c')->queryAll(true, [':c'=>$customerId]);
        foreach ($rows as &$row) {
            $row['kind'] = 'lost';
            $row['id'] = 'lost:' . $row['id'];
            $row['read_at'] = $row['read_at'] ?: $row['returned_at'];
            $row['message'] = $row['returned_at'] ? '前台已核实归还，感谢您的配合。'
                : '清扫时发现一件可能属于您的物品，已妥善保管。请联系前台，提供订单号和物品特征，核实后领取。';
        }
        return $rows;
    }

    public static function markRead($id, $customerId)
    {
        $db = Yii::app()->db;
        $owned = $db->createCommand('SELECT i.id' . self::SOURCE . 'WHERE i.id=:i AND o.customer_account_id=:c')
            ->queryScalar([':i'=>$id, ':c'=>$customerId]);
        if (!$owned) { throw new HotelException('消息不存在', 404); }
        $db->createCommand()->update('lost_items', ['read_at'=>HotelDate::now()], 'id=:i AND read_at IS NULL', [':i'=>$id]);
    }
}
