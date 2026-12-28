<?php
/**
 * 员工登录与退出控制器
 */
class HotelAuthController extends HotelBaseController
{
    public $layout = false;

    protected function publicActions()
    {
        return array('login', 'logout');
    }

    public function actionLogin()
    {
        if ($this->currentStaff && !Yii::app()->request->getIsPostRequest()) {
            $this->redirect(array('hotelDashboard/index'));
            return;
        }
        $error = '';
        if (Yii::app()->request->getIsPostRequest()) {
            $payload = $this->getRequestPayload();
            try {
                $user = HotelAuth::loginStaff($payload['username'] ?? '', $payload['password'] ?? '');
                $landing = $user->role==='reception' ? 'hotelRoomStatus/index' : 'hotelDashboard/index';
                OperationLogService::recordSuccess('auth', 'staff_login', 'users', $user->id, null, array('role' => $user->role), '员工登录成功');
                if ($this->isJsonOrAjax()) {
                    $this->renderJsonSuccess(array(
                        'redirect' => $this->createUrl($landing),
                        'role' => $user->role,
                        'real_name' => $user->real_name,
                    ), '登录成功');
                    return;
                }
                $this->redirect([$landing]);
                return;
            } catch (Exception $e) {
                OperationLogService::recordFailure('auth', 'staff_login', 'users', null, ($payload['username'] ?? '') . ': ' . $e->getMessage());
                if ($this->isJsonOrAjax()) {
                    $this->respondException($e);
                    return;
                }
                $error = $e->getMessage();
            }
        }
        $this->render('login', array(
            'error' => $error,
            'csrf' => HotelAuth::csrfToken(),
        ));
    }

    public function actionLogout()
    {
        $staff = HotelAuth::currentStaff(false);
        if ($staff) {
            OperationLogService::recordSuccess('auth', 'staff_logout', 'users', $staff->id, null, null, '员工退出登录');
        }
        HotelAuth::logoutStaff();
        $this->redirect(array('hotelAuth/login'));
    }
}
