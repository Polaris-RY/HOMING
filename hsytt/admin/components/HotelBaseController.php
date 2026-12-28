<?php
/**
 * 酒店员工后台控制器基类
 * 严格隔离旧版 BaseController 模拟登录逻辑；统一强制登录、角色权限与 POST CSRF 校验。
 */
class HotelBaseController extends HotelHttpController
{
    protected const READ_ACTIONS = ['index','login','available','preview','previewchangeroom','checkin','exportcsv','print','logs','preferences','history'];
    public $layout = '//layouts/hotel';
    public $pageEyebrow = 'HMS';
    public $pageTitle = '酒店管理系统';

    /** @var HotelUser|null */
    protected $currentStaff = null;

    /**
     * 子类可覆写返回无需登录的 action 列表（仅限登录页）
     */
    protected function publicActions()
    {
        return array();
    }

    protected function beforeAction($action)
    {
        $this->currentStaff = HotelAuth::currentStaff();
        if (!$this->currentStaff && !in_array($action->getId(), $this->publicActions(), true)) {
            return $this->requireLogin('hotelAuth/login', '未登录或登录已失效，请重新登录');
        }
        return parent::beforeAction($action);
    }

    protected function requirePerm($permission)
    {
        try {
            return HotelAuth::requirePermission($permission);
        } catch (HotelException $e) {
            $this->respondException($e);
            Yii::app()->end();
        }
    }

    /** 只处理员工接口的权限、请求和响应；事务及业务校验留在服务层。 */
    protected function runStaffAction($permission, callable $operation, $message = '操作成功', $status = 200)
    {
        $staff = $this->requirePerm($permission);
        try {
            $result = $operation($this->getRequestPayload(), $staff->id);
            $this->renderJsonSuccess($result, $message, $status);
        } catch (Exception $e) {
            $this->respondException($e);
        }
    }

    protected function respondException(Exception $e)
    {
        $status = ($e instanceof HotelException) ? $e->httpStatus : 500;
        $errors = ($e instanceof HotelException) ? $e->fieldErrors : array();
        $data = ($e instanceof HotelException) ? $e->idempotentData : null;
        if ($this->isJsonOrAjax()) {
            $this->renderJsonError($e->getMessage(), $status, $errors, $data);
            return;
        }
        http_response_code($status);
        $this->render('//hotel/error', array('status' => $status, 'message' => $e->getMessage()));
    }

    protected function handleInvalidCsrf()
    {
        $this->respondException(new HotelException('CSRF 安全校验失败，请刷新页面后重试', 403));
    }
}
