<?php
/** 线下核验由前台负责；客户不能按手机号自行认领会员或长期档案。 */
class GuestIdentityService
{
    public static function bindOrderMember($orderId, $memberId, $operatorId)
    {
        $tx = HotelTransaction::begin();
        try {
            $order = HotelOrder::model()->findByPk((int)$orderId);
            if (!$order || !in_array($order->status, array('reserved','checked_in'), true)) {
                throw new HotelException('仅未结账的有效订单可绑定会员', 409);
            }
            $member = $memberId ? HotelMember::model()->findByPk((int)$memberId) : null;
            if ($memberId && (!$member || $member->status !== 'active')) {
                throw new HotelException('会员无效或已停用', 422);
            }
            $before = array('member_id'=>$order->member_id);
            $order->member_id = $member ? $member->id : null;
            $order->updated_by = $operatorId;
            $order->save(false);
            OperationLogService::recordSuccess('reservation','verify_member','orders',
                $orderId, $before, array('member_id'=>$order->member_id));
            $tx->commit();
            return ReservationService::formatOrderSummary($orderId);
        } catch (Exception $e) { $tx->rollback(); throw $e; }
    }

    public static function findMatchingProfile($docHash, $name)
    {
        $profile = HotelGuestProfile::model()->find('document_no_hash=:h', array(':h'=>$docHash));
        if ($profile && $profile->name !== $name) {
            throw new HotelException('姓名与证件档案不一致，请复核', 422);
        }
        return $profile;
    }

    public static function profileForVerifiedGuest($docHash, $name, $phone, $operatorId)
    {
        $profile = self::findMatchingProfile($docHash, $name);
        if ($profile) { return $profile; }
        $profile = new HotelGuestProfile();
        $profile->profile_no = HotelCodeGenerator::nextCode('GP');
        $profile->document_no_hash = $docHash;
        $profile->name = $name;
        $profile->phone = $phone;
        $profile->vip_level = 'normal';
        $profile->created_by = $operatorId;
        $profile->updated_by = $operatorId;
        if (!$profile->save()) { throw new HotelException($profile->getFirstErrorMessage(), 422); }
        return $profile;
    }
}
