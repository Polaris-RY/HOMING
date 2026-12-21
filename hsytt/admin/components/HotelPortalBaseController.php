<?php
/**
 * 客户在线端控制器基类（D01）
 * 使用独立客户会话，严禁触达员工后台任何权限或写操作。
 */
class HotelPortalBaseController extends CController
{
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
        if (!in_array($action->getId(), $this->publicActions(), true) && !$this->currentCustomer) {
            if ($this->isJsonOrAjax() || Yii::app()->request->getIsPostRequest()) {
                $this->renderJsonError('请先登录宾客账号', 401);
            } else {
                $this->redirect(array('hotelPortal/login'));
            }
            return false;
        }
        $reads = explode(',', 'index,available,login,register,myorders,order,statements,notifications,inbox,noticecount');
        if (!Yii::app()->request->getIsPostRequest() && !in_array(strtolower($action->getId()), $reads, true)) {
            $this->renderJsonError('此操作必须使用 POST 请求', 405);
            return false;
        }
        if (Yii::app()->request->getIsPostRequest()) {
            $token = $this->extractCsrfToken();
            if (!HotelAuth::verifyCsrf($token)) {
                $this->renderJsonError('CSRF 校验失败，请刷新页面', 403);
                return false;
            }
        }
        return parent::beforeAction($action);
    }

    protected function isJsonOrAjax()
    {
        if (Yii::app()->request->getIsAjaxRequest()) {
            return true;
        }
        $accept = isset($_SERVER['HTTP_ACCEPT']) ? $_SERVER['HTTP_ACCEPT'] : '';
        $ct = isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '';
        return stripos($accept, 'application/json') !== false || stripos($ct, 'application/json') !== false;
    }

    protected function getRequestPayload()
    {
        $ct = isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '';
        if (stripos($ct, 'application/json') !== false) {
            $raw = file_get_contents('php://input');
            $decoded = json_decode($raw, true);
            return is_array($decoded) ? $decoded : array();
        }
        return $_POST;
    }

    protected function extractCsrfToken()
    {
        if (!empty($_SERVER['HTTP_X_CSRF_TOKEN'])) {
            return $_SERVER['HTTP_X_CSRF_TOKEN'];
        }
        $payload = $this->getRequestPayload();
        return isset($payload['_csrf']) ? $payload['_csrf'] : (isset($_POST['_csrf']) ? $_POST['_csrf'] : '');
    }

    protected function renderJsonSuccess($data = null, $message = '操作成功', $status = 200)
    {
        $this->sendJson((int)$status, array('success' => true, 'message' => $message, 'data' => $data, 'errors' => array()));
    }

    protected function renderJsonError($message, $status = 422, $errors = array())
    {
        $this->sendJson((int)$status, array('success' => false, 'message' => $message, 'data' => null, 'errors' => $errors));
    }

    private function sendJson($status, array $body)
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=UTF-8');
        }
        echo json_encode($body, JSON_UNESCAPED_UNICODE);
    }
}
