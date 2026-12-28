<?php
/** 两个酒店入口共用请求处理。登录身份、公开页面及可读操作由各自入口决定。 */
abstract class HotelHttpController extends CController
{
    protected const READ_ACTIONS = [];
    private $jsonPayload;

    protected function beforeAction($action)
    {
        if (Yii::app()->request->getIsPostRequest()) {
            if (!HotelAuth::verifyCsrf($this->extractCsrfToken())) {
                $this->handleInvalidCsrf();
                return false;
            }
        } elseif (!in_array(strtolower($action->getId()), static::READ_ACTIONS, true)) {
            $this->renderJsonError('此操作必须使用 POST 请求', 405);
            return false;
        }
        return parent::beforeAction($action);
    }

    protected function requireLogin($route, $message)
    {
        if ($this->isJsonOrAjax() || Yii::app()->request->getIsPostRequest()) {
            $this->renderJsonError($message, 401);
        } else {
            $this->redirect([$route]);
        }
        return false;
    }

    abstract protected function handleInvalidCsrf();

    protected function isJsonOrAjax()
    {
        return Yii::app()->request->getIsAjaxRequest()
            || stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false
            || stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false;
    }

    protected function getRequestPayload()
    {
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === false) { return $_POST; }
        // 请求体里的 CSRF 和业务字段共用一次解析。
        if ($this->jsonPayload === null) {
            $data = json_decode(file_get_contents('php://input'), true);
            $this->jsonPayload = is_array($data) ? $data : [];
        }
        return $this->jsonPayload;
    }

    protected function extractCsrfToken()
    {
        if (!empty($_SERVER['HTTP_X_CSRF_TOKEN'])) { return $_SERVER['HTTP_X_CSRF_TOKEN']; }
        return $this->getRequestPayload()['_csrf'] ?? $_POST['_csrf'] ?? '';
    }

    protected function renderJsonSuccess($data = null, $message = '操作成功', $status = 200)
    {
        $this->sendJson($status, true, $message, $data, []);
    }

    protected function renderJsonError($message, $status = 422, $errors = [], $data = null)
    {
        $this->sendJson($status, false, $message, $data, $errors);
    }

    private function sendJson($status, $success, $message, $data, $errors)
    {
        if (!headers_sent()) {
            http_response_code((int)$status);
            header('Content-Type: application/json; charset=UTF-8');
        }
        echo json_encode(compact('success','message','data','errors'), JSON_UNESCAPED_UNICODE);
    }
}
