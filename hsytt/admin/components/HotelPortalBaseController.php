<?php
/**
 * 客户在线端控制器基类（D01）
 * 使用独立客户会话，严禁触达员工后台任何权限或写操作。
 */
class HotelPortalBaseController extends HotelHttpController
{
    protected const READ_ACTIONS = ['index','available','login','register','myorders','cart','order','statements','notifications','inbox','noticecount'];
    public $layout = '//layouts/hotel_portal';
    public $pageTitle = '宾客在线预订';

    /** @var HotelCustomerAccount|null */
    protected $currentCustomer = null;

    protected function publicActions()
    {
        return array('index', 'available', 'login', 'register', 'logout');
    }

    protected function beforeAction($action)
    {
        $this->currentCustomer = HotelAuth::currentCustomer();
        if (!$this->currentCustomer && !in_array($action->getId(), $this->publicActions(), true)) {
            return $this->requireLogin('hotelPortal/login', '请先登录宾客账号');
        }
        return parent::beforeAction($action);
    }

    protected function handleInvalidCsrf()
    {
        $this->renderJsonError('CSRF 校验失败，请刷新页面', 403);
    }
}
