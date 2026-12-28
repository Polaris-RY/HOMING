<?php
class ProfileReviewService
{
    public const LABELS = ['pending'=>'待核实', 'duplicate'=>'确认重复', 'different'=>'不同人'];
    private const MATCH = "((a.document_no_hash IS NOT NULL AND a.document_no_hash=b.document_no_hash)
        OR (a.name=b.name AND a.phone<>'' AND a.phone=b.phone))";

    public static function pairs($keyword)
    {
        $filter = '';
        $params = [];
        if ($keyword !== '') {
            $filter = " AND (a.name LIKE :kw ESCAPE '!' OR b.name LIKE :kw ESCAPE '!' OR a.phone LIKE :kw ESCAPE '!'
                OR b.phone LIKE :kw ESCAPE '!' OR a.profile_no LIKE :kw ESCAPE '!' OR b.profile_no LIKE :kw ESCAPE '!'
                OR EXISTS (SELECT 1 FROM customer_accounts c JOIN members m ON c.member_id=m.id
                    WHERE c.guest_profile_id IN (a.id,b.id) AND m.member_no LIKE :kw ESCAPE '!'))";
            $params[':kw'] = HotelSearch::like($keyword);
        }
        return Yii::app()->db->createCommand("SELECT a.id,b.id other_id, COALESCE(r.decision,'pending') decision,
                r.reviewed_at,u.real_name, a.document_no_hash=b.document_no_hash same_document,
                (a.document_no_hash IS NOT NULL AND b.document_no_hash IS NOT NULL AND a.document_no_hash<>b.document_no_hash) different_documents
            FROM guest_profiles a JOIN guest_profiles b ON b.id>a.id AND " . self::MATCH . "
            LEFT JOIN profile_reviews r ON r.profile_id=a.id AND r.other_id=b.id
            LEFT JOIN users u ON u.id=r.reviewed_by WHERE 1=1 $filter
            ORDER BY (r.decision IS NULL OR r.decision='pending') DESC,b.id DESC,a.id")->queryAll(true,$params);
    }

    public static function compare($pairs)
    {
        $ids = array_unique(array_merge(array_column($pairs,'id'),array_column($pairs,'other_id')));
        if (!$ids) { return []; }
        $sql = "SELECT p.id,p.profile_no,p.name,p.phone,p.birthday,p.document_no_hash IS NOT NULL verified,
                (SELECT COUNT(DISTINCT s.order_id) FROM guests g JOIN order_rooms s ON s.id=g.order_room_id WHERE g.guest_profile_id=p.id) stays,
                (SELECT GROUP_CONCAT(DISTINCT m.member_no SEPARATOR '、') FROM customer_accounts c JOIN members m ON m.id=c.member_id WHERE c.guest_profile_id=p.id) member_no
            FROM guest_profiles p WHERE p.id IN (" . implode(',',array_map('intval',$ids)) . ')';
        return array_column(Yii::app()->db->createCommand($sql)->queryAll(),null,'id');
    }

    public static function decide($id, $other, $decision, $operator)
    {
        if ($id >= $other || !is_string($decision) || !isset(self::LABELS[$decision])) {
            throw new HotelException('请选择有效的档案组合与核对结果',422);
        }
        $tx = HotelTransaction::begin();
        try {
            $db = Yii::app()->db;
            $pair = $db->createCommand("SELECT a.profile_no,b.profile_no other_no,a.document_no_hash=b.document_no_hash same_document
                FROM guest_profiles a JOIN guest_profiles b ON " . self::MATCH . " WHERE a.id=:a AND b.id=:b")
                ->queryRow(true,[':a'=>$id,':b'=>$other]);
            if (!$pair) { throw new HotelException('档案信息已变动，请刷新后重新核对',409); }
            if (($decision==='different' && $pair['same_document']) || ($decision==='duplicate' && (string)$pair['same_document']==='0')) {
                throw new HotelException('核对结果与已登记证件冲突，请复核两份档案',422);
            }
            $db->createCommand('INSERT INTO profile_reviews(profile_id,other_id,decision,reviewed_by,reviewed_at)
                VALUES(:a,:b,:d,:u,NOW()) ON DUPLICATE KEY UPDATE decision=:d,reviewed_by=:u,reviewed_at=NOW()')
                ->execute([':a'=>$id,':b'=>$other,':d'=>$decision,':u'=>$operator]);
            OperationLogService::recordSuccess('profile','review_profiles','guest_profiles',$id,null,
                ['profile_no'=>$pair['profile_no'],'other_profile_no'=>$pair['other_no'],'decision'=>self::LABELS[$decision]]);
            $tx->commit();
        } catch (Exception $e) { $tx->rollback(); throw $e; }
    }
}
