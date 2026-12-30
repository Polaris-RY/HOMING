<?php
/** 酒店入口仅允许访问白名单中的控制器。 */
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
