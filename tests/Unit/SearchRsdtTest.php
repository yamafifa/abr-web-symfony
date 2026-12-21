<?php

namespace App\Tests\Unit;

use App\Entity\Rsdt;
use App\Repository\RsdtRepository;
use App\Search\RsdtSearchCriteria;
use App\UseCase\SearchRsdt;
use PHPUnit\Framework\TestCase;

/** SQL を実行する回数（本物の DB で探すテストは tests/Integration/SearchRsdtTest.php） */
final class SearchRsdtTest extends TestCase
{
    public function test0件なら一覧のSQLを実行しない(): void
    {
        $rsdts = $this->createMock(RsdtRepository::class);
        $rsdts->expects(self::once())->method('countBy')->willReturn(0);
        $rsdts->expects(self::never())->method('searchPage');

        $r = (new SearchRsdt($rsdts))->call(new RsdtSearchCriteria(city: '存在しない市'), 5, 15);

        self::assertSame([[], 0, 1, 1], [$r->rows, $r->total, $r->page, $r->totalPages]);
    }

    public function test1件でもあれば一覧のSQLを1回実行する(): void
    {
        $row = Rsdt::fromColumns(['city' => '千代田区']);
        $rsdts = $this->createMock(RsdtRepository::class);
        $rsdts->expects(self::once())->method('countBy')->willReturn(1);
        $rsdts->expects(self::once())->method('searchPage')->with(self::anything(), 0, 15)->willReturn([$row]);

        $r = (new SearchRsdt($rsdts))->call(new RsdtSearchCriteria(), 1, 15);

        self::assertSame([[$row], 1], [$r->rows, $r->total]);
    }
}
