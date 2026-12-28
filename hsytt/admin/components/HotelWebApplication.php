<?php
/** 保留总项目里的老师代码，但酒店入口只路由到酒店控制器。 */
class HotelWebApplication extends CWebApplication
{
    public function createController($route, $owner = null)
    {
        $name = explode('/', trim($route, '/'))[0];
        $allowed = array('hotelAdmin','hotelAuth','hotelBilling','hotelCheckout',
            'hotelDashboard','hotelNightAudit','hotelPortal','hotelProfile','hotelReport',
            'hotelReservation','hotelRoomStatus','hotelService','hotelStay','hotelShift');
        if ($name !== '' && !in_array($name, $allowed, true)) { return null; }
        return parent::createController($route, $owner);
    }
}
