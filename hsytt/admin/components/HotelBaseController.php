<?php
/**
 * 酒店员工后台控制器基类
 * 严格隔离旧版 BaseController 模拟登录逻辑；统一强制登录、角色权限与 POST CSRF 校验。
 */
class HotelBaseController extends CController
{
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
        $actionId = $action->getId();
        if (!in_array($actionId, $this->publicActions(), true)) {
            $this->currentStaff = HotelAuth::currentStaff();
            if (!$this->currentStaff) {
                $this->handleUnauthenticated();
                return false;
            }
        } else {
            $this->currentStaff = HotelAuth::currentStaff();
        }

        $reads = explode(',', 'index,login,available,preview,previewchangeroom,checkin,exportcsv,print,logs,preferences');
        if (!Yii::app()->request->getIsPostRequest() && !in_array(strtolower($action->getId()), $reads, true)) {
            $this->renderJsonError('此操作必须使用 POST 请求', 405);
            return false;
        }
        if (Yii::app()->request->getIsPostRequest()) {
            $token = $this->extractCsrfToken();
            if (!HotelAuth::verifyCsrf($token)) {
                $this->handleInvalidCsrf();
                return false;
            }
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
        $this->sendJson((int)$status, array(
            'success' => true,
            'message' => $message,
            'data' => $data,
            'errors' => array(),
        ));
    }

    protected function renderJsonError($message, $status = 422, $errors = array(), $data = null)
    {
        $this->sendJson((int)$status, array(
            'success' => false,
            'message' => $message,
            'data' => $data,
            'errors' => $errors,
        ));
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

    private function handleUnauthenticated()
    {
        if ($this->isJsonOrAjax() || Yii::app()->request->getIsPostRequest()) {
            $this->renderJsonError('未登录或登录已失效，请重新登录', 401);
        } else {
            $this->redirect(array('hotelAuth/login'));
        }
    }

    private function handleInvalidCsrf()
    {
        if ($this->isJsonOrAjax()) {
            $this->renderJsonError('CSRF 安全校验失败，请刷新页面后重试', 403);
        } else {
            http_response_code(403);
            $this->render('//hotel/error', array('status' => 403, 'message' => 'CSRF 安全校验失败，请刷新页面后重试'));
        }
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
