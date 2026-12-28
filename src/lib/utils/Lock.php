<?php
namespace iboxs\basic\lib\utils;

use iboxs\redis\Redis;

class Lock {
    /** @var string|null 当前实例持有锁的标识 */
    protected ?string $token = null;

    public function __construct(
        protected string $key
    )
    {
    }

    /**
     * 检查锁是否空闲，或尝试获取锁。
     * @param bool $lock 是否尝试获取锁
     * @param int $expire 锁超时时间（秒）
     * @return bool 锁空闲或成功获取锁时返回 true
     */
    public function checkLock(bool $lock=false,int $expire=600):bool {
        if ($lock) {
            return $this->setLock($expire);
        }

        return !Redis::basic()->exists($this->key);
    }

    /**
     * 仅释放当前实例持有的锁。
     * @return bool 是否成功释放锁
     */
    public function unLock():bool {
        if ($this->token === null) {
            return false;
        }

        $redis = Redis::basic();
        $script = "if redis.call('get', KEYS[1]) == ARGV[1] then return redis.call('del', KEYS[1]) else return 0 end";
        $result = $redis->handler->eval($script, [$redis->operationKey($this->key), $this->token], 1);
        $this->token = null;

        return $result === 1;
    }

    /**
     * 原子地尝试获取锁。
     * @param int $expire 锁超时时间（秒），必须大于零
     * @return bool 是否成功获取锁
     */
    public function setLock($expire=600):bool {
        if (!is_int($expire) || $expire <= 0) {
            throw new \InvalidArgumentException('锁超时时间必须是大于零的整数');
        }

        $redis = Redis::basic();
        $token = bin2hex(random_bytes(16));
        $result = $redis->handler->set($redis->operationKey($this->key), $token, ['nx', 'ex' => $expire]);
        if ($result) {
            $this->token = $token;
            return true;
        }

        return false;
    }
}