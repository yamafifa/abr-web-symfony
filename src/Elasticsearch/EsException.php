<?php

namespace App\Elasticsearch;

/** Elasticsearch に接続できない・エラーが返った・応答を読めないとき。notFound は 404（インデックスが無いなど） */
final class EsException extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $notFound = false)
    {
        parent::__construct($message);
    }

    /** 応答が JSON でない・思った形でないとき。理由には応答の中身が入ることがあるので、300 文字までにする */
    public static function unreadable(string $reason): self
    {
        return new self('Elasticsearch の応答を読めませんでした: '.mb_substr($reason, 0, 300));
    }
}
