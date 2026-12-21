<?php

namespace App\Tests\Unit;

use App\Elasticsearch\EsClient;
use App\Search\RsdtSearchCriteria;
use App\UseCase\SearchRsdtEs;
use App\UseCase\SearchRsdtEsResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Elasticsearch の応答がおかしいときの動き（偽の応答を使う。本物で探すテストは tests/Integration/SearchRsdtEsTest.php） */
final class SearchRsdtEsTest extends TestCase
{
    private const string KEY = '131016_0001001_006_001_';

    /** @param list<MockResponse> $responses 呼ばれる順の偽の応答 */
    private static function search(array $responses, ?string $after = null): SearchRsdtEsResult
    {
        return (new SearchRsdtEs(new EsClient(new MockHttpClient($responses), 'http://es.test')))->call(new RsdtSearchCriteria(), 15, $after);
    }

    /** @param list<string> $keys */
    private static function hits(array $keys, int $total): MockResponse
    {
        return new MockResponse((string) json_encode(['hits' => [
            'total' => ['value' => $total],
            'hits' => array_map(fn (string $key) => ['_index' => 'rsdt_20261121-215617', '_source' => ['key' => $key, 'city' => '千代田区']], $keys),
        ]]));
    }

    private static function assertUnreadable(SearchRsdtEsResult $r): void
    {
        self::assertStringStartsWith('Elasticsearch の応答を読めませんでした: ', (string) $r->error);
        self::assertSame([[], 0], [$r->rows, $r->total]);
    }

    /** @return iterable<string, array{string}> */
    public static function unreadableBodies(): iterable
    {
        yield 'HTML' => ['<html><body>Bad Gateway</body></html>'];
        yield '空' => [''];
        yield 'null' => ['null'];
        yield '文字列' => ['"ok"'];
        yield '途中で終わる JSON' => ['{"hits":{"total":'];
        yield '空のオブジェクト' => ['{}'];
        yield 'hits が無い' => ['{"hits":{"total":{"value":1}}}'];
        yield '件数が無い' => ['{"hits":{"hits":[]}}'];
        yield '件数が数でない' => ['{"hits":{"total":{"value":"x"},"hits":[]}}'];
        yield '行がオブジェクトでない' => ['{"hits":{"total":{"value":1},"hits":["x"]}}'];
        yield '行に _source が無い' => ['{"hits":{"total":{"value":1},"hits":[{"_index":"rsdt"}]}}'];
        yield '行にキーが無い' => ['{"hits":{"total":{"value":1},"hits":[{"_source":{}}]}}'];
    }

    #[DataProvider('unreadableBodies')]
    public function test検索の応答を読めなければエラーの文を返す(string $body): void
    {
        self::assertUnreadable(self::search([new MockResponse($body)]));
    }

    /** @return iterable<string, array{string}> */
    public static function unreadableCounts(): iterable
    {
        yield 'JSON でない' => ['<html></html>'];
        yield 'count が無い' => ['{}'];
        yield 'count が数でない' => ['{"count":"x"}'];
    }

    #[DataProvider('unreadableCounts')]
    public function test件数の応答を読めなければエラーの文を返す(string $body): void
    {
        self::assertUnreadable(self::search([self::hits([self::KEY], 1), new MockResponse($body)]));
    }

    public function test行に必須の列が無ければエラーの文を返す(): void
    {
        $hits = new MockResponse('{"hits":{"total":{"value":1},"hits":[{"_source":{"key":"'.self::KEY.'"}}]}}');

        self::assertUnreadable(self::search([$hits, new MockResponse('{"count":0}')]));
    }

    /** @return iterable<string, array{mixed}> */
    public static function badCities(): iterable
    {
        yield '配列' => [['千代田区']];
        yield 'オブジェクト' => [['a' => '千代田区']];
        yield '数' => [1];
    }

    #[DataProvider('badCities')]
    public function test列の値が文字列でなければエラーの文を返す(mixed $city): void
    {
        $hits = new MockResponse((string) json_encode(['hits' => ['total' => ['value' => 1], 'hits' => [['_source' => ['key' => self::KEY, 'city' => $city]]]]]));

        self::assertUnreadable(self::search([$hits, new MockResponse('{"count":0}')]));
    }

    public function testエラーの文に入れる応答は300文字まで(): void
    {
        $prefix = 'Elasticsearch の応答を読めませんでした: ';
        self::assertSame($prefix.str_repeat('あ', 300), self::search([new MockResponse(str_repeat('あ', 301))])->error);

        $source = ['key' => self::KEY, 'city' => '千代田区', 'efct_date' => str_repeat('9', 1000)];
        $hits = new MockResponse((string) json_encode(['hits' => ['total' => ['value' => 1], 'hits' => [['_source' => $source]]]]));
        self::assertSame(mb_strlen($prefix) + 300, mb_strlen((string) self::search([$hits, new MockResponse('{"count":0}')])->error));
    }

    public function testエラーの応答は番号と本文を出す(): void
    {
        $r = self::search([new MockResponse('Bad Gateway', ['http_code' => 502])]);

        self::assertSame('Elasticsearch が 502 を返しました: Bad Gateway', $r->error);
    }

    public function test正しい応答は行と件数を返す(): void
    {
        $r = self::search([self::hits([self::KEY], 1), new MockResponse('{"count":0}')]);

        self::assertSame([null, 1, 1, 1], [$r->error, count($r->rows), $r->total, $r->from]);
        self::assertSame('2026-11-21 21:56:17', $r->builtAt());
    }

    public function test次への先に行が無ければ最後の1ページを出す(): void
    {
        $r = self::search([self::hits([], 1), self::hits([self::KEY], 1), new MockResponse('{"count":0}')], after: '999999_9999999_999_999_');

        self::assertSame([null, 1, 1], [$r->error, count($r->rows), $r->total]);
    }
}
