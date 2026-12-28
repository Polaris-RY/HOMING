<?php
/** 同一关键词在数据库中过滤后再分页；% 和 _ 按用户输入的普通字符匹配。 */
class HotelSearch
{
    public static function keyword($value)
    {
        if (!is_string($value) || mb_strlen($value,'UTF-8') > 100) {
            throw new CHttpException(422, '搜索关键词最多 100 字');
        }
        return trim($value);
    }

    public static function like($keyword)
    {
        return '%' . strtr($keyword, ['!'=>'!!', '%'=>'!%', '_'=>'!_']) . '%';
    }

    /** 列名由调用方固定，搜索值始终通过 :kw 绑定。 */
    public static function matches(array $columns)
    {
        return '(' . implode(' OR ', array_map(static fn($col)=>$col . " LIKE :kw ESCAPE '!'", $columns)) . ')';
    }

    public static function page($page, $size = 25)
    {
        $page = max(1, min(1000000, (int)$page));
        return ['page'=>$page, 'offset'=>($page-1)*$size, 'size'=>$size, 'limit'=>$size+1, 'more'=>false];
    }

    /** 多读一行判断是否还有下一页，避免逐个列表额外执行 COUNT。 */
    private static function finishPage(array $rows, &$paging)
    {
        $paging['more'] = count($rows) > $paging['size'];
        if ($paging['more']) { array_pop($rows); }
        return $rows;
    }

    public static function queryPage($sql, array $params, &$paging)
    {
        $sql .= ' LIMIT ' . (int)$paging['limit'] . ' OFFSET ' . (int)$paging['offset'];
        return self::finishPage(Yii::app()->db->createCommand($sql)->queryAll(true,$params), $paging);
    }

    public static function modelPage($model, array $criteria, &$paging)
    {
        $criteria['limit'] = $paging['limit'];
        $criteria['offset'] = $paging['offset'];
        return self::finishPage($model->findAll($criteria), $paging);
    }

    public static function logs($accounts, $keyword, &$paging)
    {
        $condition = $accounts ? "target_type='users'" : "target_type<>'users'";
        $params = [];
        if ($keyword !== '') {
            $condition .= ' AND ' . self::matches(['operator_name','action','module','target_type','target_id',
                'description','created_at','result','after_data']);
            $params[':kw'] = self::like($keyword);
        }
        return self::modelPage(HotelOperationLog::model(), ['condition'=>$condition,'params'=>$params,'order'=>'id DESC'], $paging);
    }

    /** 只用 EXISTS 筛选订单，避免筛掉同单其他房间或同住人。外层订单别名为 o。 */
    public static function orderCondition()
    {
        $order = self::matches(['o.order_no','o.contact_name','o.contact_phone','o.group_name']);
        $room = self::matches(['x.room_no_snapshot','x.room_type_name_snapshot','y.name','y.phone']);
        $payment = self::matches(['p.payment_no','p.external_reference']);
        return "($order
            OR EXISTS (SELECT 1 FROM order_rooms x LEFT JOIN guests y ON y.order_room_id=x.id
                WHERE x.order_id=o.id AND $room)
            OR EXISTS (SELECT 1 FROM bills b1 WHERE b1.order_id=o.id AND b1.bill_no LIKE :kw ESCAPE '!')
            OR EXISTS (SELECT 1 FROM payments p WHERE p.order_id=o.id AND $payment)
            OR EXISTS (SELECT 1 FROM expense_items e1 WHERE e1.order_id=o.id AND e1.expense_no LIKE :kw ESCAPE '!')
            OR EXISTS (SELECT 1 FROM members m WHERE m.id=o.member_id AND m.member_no LIKE :kw ESCAPE '!'))";
    }
}
