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
        $now = date('Y-m-d H:i:s');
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
        foreach ($this->getErrors() as $msgs) {
            if (!empty($msgs)) {
                return $msgs[0];
            }
        }
        return '数据校验失败';
    }
}
