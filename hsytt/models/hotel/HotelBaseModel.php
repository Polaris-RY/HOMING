<?php
/**
 * 酒店业务模型基类
 * 不继承带教学示例副作用的旧 BaseModel，直接基于 CActiveRecord 提供统一时间戳与错误提取。
 */
abstract class HotelBaseModel extends CActiveRecord
{
    /**
     * 保存前自动维护 created_at / updated_at（酒店本地时间 Asia/Shanghai）
     */
    protected function beforeSave()
    {
        if (!parent::beforeSave()) {
            return false;
        }
        $now = HotelDate::now();
        if ($this->getIsNewRecord() && $this->hasAttribute('created_at') && empty($this->created_at)) {
            $this->created_at = $now;
        }
        if ($this->hasAttribute('updated_at')) {
            $this->updated_at = $now;
        }
        return true;
    }

    /**
     * 提取字段校验错误为扁平数组 [field => firstMessage]
     */
    public function getFlatErrors()
    {
        $out = array();
        foreach ($this->getErrors() as $attr => $msgs) {
            if (!empty($msgs)) {
                $out[$attr] = $msgs[0];
            }
        }
        return $out;
    }

    /**
     * 获取第一条人类可读错误消息
     */
    public function getFirstErrorMessage()
    {
        $errors = $this->getFlatErrors();
        return $errors ? reset($errors) : '数据校验失败';
    }

    /** 需要返回字段提示的表单保存失败时，由上层事务统一回滚。 */
    public function saveOrFail()
    {
        if (!$this->save()) {
            throw new HotelException($this->getFirstErrorMessage(), 422, $this->getFlatErrors());
        }
    }
}
