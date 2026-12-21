# abr-web-symfony

ABR（アドレス・ベース・レジストリ）の住居表示-住居マスター（`mt_rsdtdsp_rsdt`、東京都 1,752,573 件）を検索して、一覧表示・編集・削除する Web アプリの PHP Symfony 版です。
[abr-batch](https://github.com/yamafifa/abr-batch) で確かめた「大量のデータを部分一致で探すなら、元の DB ではなく、検索用のデータを作る」という考え方の効果を、DB 検索と Elasticsearch 検索の画面で比べられるようにしています。

- PHP 8.5 ＋ Symfony 8.1.15 ＋ Doctrine ORM 3.7 ＋ Twig ＋ Symfony Form ＋ Tailwind CSS 4 ＋ Stimulus（AssetMapper）＋ PHPUnit 13
- 構成は「Controller → ユースケース → Repository → Entity」（`src/UseCase/`）
- DB は [abr-batch](https://github.com/yamafifa/abr-batch) の MySQL を共用します（テーブルも abr-batch で作ったもの）
- JS と CSS は AssetMapper（Symfony の仕組み）で配るので、Node.js でのビルドは要りません
- ほかの版：[TypeScript（Next.js）](https://github.com/yamafifa/abr-web-ts)・[Ruby on Rails](https://github.com/yamafifa/abr-web-rails)・[Laravel](https://github.com/yamafifa/abr-web-laravel)・[Spring Boot](https://github.com/yamafifa/abr-web-spring)

## 検索の速さ：DB 検索と Elasticsearch 検索

本番モードで画面全体を返すまでの時間（2026-11-23 に、3 回測った値）：

| 条件 | DB 検索（`/`） | Elasticsearch 検索（`/es`） |
|---|---|---|
| 市区町村「町田」＋町字「木曽」 | 2.04〜2.11 秒 | 0.014 秒 |
| 町字「西」 | 0.85〜0.88 秒 | 0.018〜0.019 秒 |
| 条件なし | 0.26 秒 | 0.013〜0.014 秒 |

- 本番モードは、`APP_ENV=prod APP_DEBUG=0` で `cache:clear`・`tailwind:build`・`asset-map:compile` をしてから、OPcache（PHP のコードを変換した結果をメモリに取っておく仕組み）を有効にした PHP の簡易サーバーで動かしました（`php -d variables_order=EGPCS -d opcache.enable_cli=1 -S 127.0.0.1:3003 -t public`）。測り終えたら `public/assets` と `var/cache/prod` を消して、開発モードに戻します
- `-d variables_order=EGPCS` が無いと、PHP の簡易サーバーに環境変数が渡らず、`APP_ENV=prod` を付けても開発モードで動きます
- 開発モード（`php -S`）では、Elasticsearch 検索が 0.035〜0.042 秒でした。画面の下のツールバー用に、毎回 SQL などを記録する分がかかっていました
- DB 検索は `city LIKE '%町田%'` のような部分一致です。前に `%` が付く LIKE は MySQL のインデックスが効かないので、毎回約 175 万行をすべて読みます
- Elasticsearch 検索は、abr-batch の `npm run es:index` で作った検索用のインデックスから探します。条件の意味と画面は DB 検索と同じです
- 詳しくは下の「[Elasticsearch 検索](#elasticsearch-検索)」を参照

## できること

- **検索**：市区町村・町字・丁目などで探して、一覧を出します。DB 検索（`/`）と Elasticsearch 検索（`/es`）の 2 つがあり、条件と画面は同じです
- **編集・削除**：abr-batch の差分更新バッチ（v4）のテストデータを作りやすくするために付けました

## 動かし方

1. abr-batch で DB を起動して、データを入れておく（abr-batch の README「動かし方」を参照）
2. Elasticsearch 検索を使うときは、abr-batch で `npm run es:index` を実行しておく（約 1 分）
3. このリポジトリで：

```bash
composer install                  # 最後に importmap:install も動き、Stimulus を assets/vendor/ に落とす
php bin/console tailwind:build    # 初回は Tailwind の単体プログラム（v4.3.4）を var/tailwind/ に落とす
php -S 127.0.0.1:3000 -t public   # http://127.0.0.1:3000
```

- 起動と停止の詳しいやり方は [docs/start-stop.md](docs/start-stop.md) にあります
- 編集・削除したデータは、abr-batch で `npm run import:v3`（約 15 秒）を実行すると元に戻せます
- **`doctrine:schema:update` などの、DB を作り直すコマンドは使えません。** DB を abr-batch と共用しているので、[src/Console/DbCommandGuard.php](src/Console/DbCommandGuard.php) で止めています。例えば `doctrine:schema:update` は、このアプリの知らないテーブル（Rails・Prisma の管理表）を DROP しようとします（`--dump-sql` で SQL だけ出して確かめた）
- 開発中は、画面の下に Symfony のツールバー（web-profiler）が出ます。実行した SQL や時間を見られます

## Elasticsearch 検索

DB 検索（`/`）はそのまま残して、Elasticsearch で探す一覧（`/es`）を別に作りました。上のメニューで切り替えられます。それぞれの画面には、もう一方で同じ条件を検索するリンク（「同じ条件で DB 検索」「同じ条件で Elasticsearch 検索」）があります。

- **中身は `npm run es:index` を実行した時点の DB のコピー**です。画面に作成日時を出しています。アプリで編集・削除すると DB は変わりますが、Elasticsearch の中身は次に `es:index` を実行するまで古いままです。結果が食い違ったときは、DB 検索の画面と見比べてください
- **ページ送りは「最初へ・前へ・次へ・最後へ」**で、ページ番号はありません。Elasticsearch は、先頭から 10,000 件より先へページ番号で進めないため、前のページの最後の行の主キーを渡して、その続きから取る方法（search_after）にしました
- **文字の扱いは MySQL に合わせています**：MySQL（utf8mb4_unicode_ci）は全角と半角、ひらがなとカタカナ、濁点の有無などを同じ文字として扱います。Elasticsearch でも同じ結果になるよう、入れる側（abr-batch の `src/lib/fold.ts`）と探す側（[src/Support/RsdtFold.php](src/Support/RsdtFold.php)）で同じように文字をそろえています。DB にある値すべて（1,159 種類）で、abr-batch と結果が同じになることを確かめました。直すときは abr-batch と、ほかの版の同じ処理もすべて直します
- **検索条件の半角カナは、受け取るときに全角カナにします**（「ﾊﾟ」→「パ」）。DB 検索と Elasticsearch 検索の両方にかかります。MySQL は半角の「ﾊﾟ」を「ﾊ」と「ﾟ」の 2 文字として探すので、そのままでは Elasticsearch 検索と件数が合わないためです。変えるのは半角カナだけで、互換漢字や丸数字は変えません（[src/Search/RsdtListQuery.php](src/Search/RsdtListQuery.php)）
- Elasticsearch には Symfony の HttpClient でつなぎます（[src/Elasticsearch/EsClient.php](src/Elasticsearch/EsClient.php)）。HttpClient は AssetMapper などが使うのでもともと入っていましたが、直接使うので `composer.json` にも書きました。接続先は `.env` の `ES_URL` です（`http://127.0.0.1:9200` を書いてあります）。接続できないとき・応答を読めないとき（JSON でない、形が違う）は、画面にエラーメッセージを出します
- 検索結果は `Rsdt::fromColumns()` でエンティティにして、DB 検索と同じ表の部品で出します（DB には保存しません）

## 構成

| 場所 | 内容 |
|---|---|
| `src/Entity/Rsdt.php` | Doctrine のエンティティ。複合主キー（`#[ORM\Id]` を 5 つ）、17 列の決まり、住所の表示、値の書き換え（`update()`） |
| `src/Repository/RsdtRepository.php` | SQL を組み立てる所：検索・件数・1 件取る（ロック付きも）・削除 |
| `src/Search/` | 検索条件（`RsdtSearchCriteria`）と、一覧の URL ⇔ 検索条件・件数・ページ（`RsdtListQuery`）、Elasticsearch 検索の URL ⇔ 検索条件・件数・after・before・last（`RsdtEsListQuery`） |
| `src/Form/RsdtType.php` | 編集フォームと入力チェック（Symfony Form ＋ Validator） |
| `src/UseCase/` | ユースケース：`SearchRsdt`（ページ番号の補正もここ）・`SearchRsdtEs`（Elasticsearch で検索）・`GetRsdt`・`UpdateRsdt`・`DeleteRsdt` |
| `src/Controller/RsdtController.php` | パラメーターを読む → ユースケースを呼ぶ → 表示・redirect。ルートも属性（`#[Route]`）でここに書く |
| `src/Controller/EsRsdtController.php` | Elasticsearch 検索の一覧。編集・削除は `RsdtController` の画面を使う |
| `src/Elasticsearch/` | Elasticsearch の REST API を呼ぶ（`EsClient`）と、そのエラー |
| `src/Support/RsdtFold.php` | Elasticsearch で探す前に、文字をそろえる（MySQL と同じ結果にするため） |
| `src/Support/Pager.php`・`src/Twig/AppExtension.php` | ページャーに出すページ番号と、それをテンプレートで使う関数 |
| `templates/` | Twig：レイアウト・お知らせ・確認モーダル・一覧・一覧の表・編集・検索フォーム・削除ボタン・ページャー・404。`templates/es/` は Elasticsearch 検索の一覧とページ送り |
| `assets/controllers/` | Stimulus：確認モーダル（`confirm`）・お知らせを消す（`flash`）・件数を変えたら送る（`auto-submit`） |
| `src/Console/DbCommandGuard.php` | DB を作り直すコマンドを止める |

[Laravel 版](https://github.com/yamafifa/abr-web-laravel)との違い：

- **入力チェックに通らないとき、redirect せずに編集画面をそのまま出します**（HTTP 422）。Laravel 版は、編集画面に redirect して、入力値とエラーをセッションで渡します。Symfony Form はこの形がふつうです
- **フォームの項目名に、フォームの名前が付きます**（`city` ではなく `rsdt[city]`）
- 前後の空白を取る・空文字を NULL にするのは、Symfony Form の TextType が最初からやります（Laravel はミドルウェア）
- **CSRF 対策は Symfony 8 の既定の「ステートレス」方式です。** セッションにトークンを置かず、送り元（`Origin` ヘッダー）が同じサイトかを見ます。JS が動くときは、`csrf_protection_controller.js` が乱数のトークンを作り、フォームとクッキーの両方に入れて送ります
- エンティティの列は `public private(set)`（PHP 8.4 の書き方）にしました。外からは読めますが、書き換えはエンティティの中の `update()` だけです
- DB を作り直すコマンドの止め方：Laravel 版は例外を投げますが、こちらは Symfony の `disableCommand()` でコマンドを動かさずに終わらせます（終了コード 113）。名前は省略形（`doctrine:sc:up` など）を解決したあとのものを見るので、省略形でも止まります

## テスト

```bash
php bin/phpunit                        # 142 件、約 30 秒
vendor/bin/phpstan analyse --memory-limit=1G  # 型の検査（レベル 8。既定の 128MB では足りずに止まる）
vendor/bin/php-cs-fixer fix --dry-run  # 書き方のチェック（直すときは --dry-run を外す）
composer audit                         # 入っているパッケージに、セキュリティの注意が出ていないか
```

- push と pull request のたびに、GitHub Actions で DB を使わない検査（書き方・型・`tests/Unit`・`composer audit`）を動かします
- `tests/Unit` は Symfony を起動しないテスト（Elasticsearch の応答がおかしいときは、偽の応答で試します）、`tests/Integration` はユースケースを本物の DB で試すテスト、`tests/Controller` は画面を通したテスト（WebTestCase）です
- DB を使うテストは、1 件ごとに dama/doctrine-test-bundle がトランザクションで取り消すので、DB の中身は変わりません
- テストも開発も同じ DB（`abr`）を使います
- Elasticsearch 検索のテストは、本物の Elasticsearch を使います。先に abr-batch で `npm run es:index` を実行しておきます

## 作ってみて分かったこと

- **Doctrine は複合主キーに対応している**：`#[ORM\Id]` を 5 つ付けるだけで、`find()` に「プロパティ名 → 値」の配列を渡して取れます。Laravel 版のように保存の WHERE を自分で作る必要はありませんでした
- **`public private(set)` のプロパティも Doctrine で読み書きできた**：Doctrine 3.7.6 で、テストで確かめました
- **雛形は、共用 DB に向かない設定になっている**：DB は PostgreSQL、テストは DB 名に `_test` を付けた別の DB を使う設定でした。MySQL の `abr` に変えて、テストも `abr` を使うようにしました。Docker の PostgreSQL を立てる `compose.yaml` も作られたので、消しました（`AGENTS.md`・Stimulus の見本も消した）
- **`doctrine:schema:update --dump-sql` を流すと、ほかのアプリの表を消す SQL が出る**：表の定義に合わせて、CHAR 型（`fixed`）と既定値（`rsdt2_id` の `''`）をエンティティに書きました。それでも、Rails・Prisma の管理表を消す SQL は出るので、コマンドごと止めています
- **ステートレスの CSRF は、テストで `Origin` ヘッダーを付けないと通らない**：ブラウザは自動で付けますが、テストのリクエストには無いので、自分で付けました。別のサイトの `Origin` で送ると更新・削除されないことも、テストで確かめています
- **composer は、依存しているパッケージに新しい版を選ぶ**：指定した版は 2 週間以上前のものでも、`doctrine/dbal` などが数日前の版になりました。`composer update --with パッケージ:版` で古い版に下げました
- **Tailwind の設定を足したあと、キャッシュを消すまで読まれなかった**：`tailwind:build` が「版が無い」と言い続けたので、`cache:clear` をしました。`tailwind:init` は対話でしか動かないので、`config/packages/symfonycasts_tailwind.yaml` と `assets/styles/app.css` を手で書きました
- **Tailwind はビルドした時点のテンプレートしか見ない**：テンプレートを書く前にビルドしたら、クラスが CSS に入っていませんでした。テンプレートを変えたら、ビルドし直します（`--watch` を付けると自動）
- **PHP CS Fixer は、説明の最後に「.」を足す**：`@Symfony` の決まり（`phpdoc_summary`）が日本語の文にも「.」を付けるので、この決まりだけ外しました
- **`php -S` だけで JS・CSS も配れた**：開発中の AssetMapper は、ファイルが無い URL を Symfony が受けて返すので、ルーター用のスクリプトは要りませんでした
- **Twig の `?:` と三項演算子を 1 つの式にまとめたら、お知らせが出なかった**：`{% if %}` に分けて書き直したら出ました。式がどう解釈されたのかは、調べていません
- **データの性質**：丁目は「一丁目」と「３丁目」の書き方が混ざっていて、「3」で「３丁目」は見つかりますが、「三丁目」は見つかりません。画面の項目名は CSV の列名のままです
- **時刻は日本時間**：`src/Kernel.php` の `boot()` で `date_default_timezone_set('Asia/Tokyo')` を呼んでいます。Symfony にはタイムゾーンの設定が無く、php.ini の `date.timezone`（この PC では UTC）に従うためです。php.ini は PC 全体の設定なので変えていません。DB の日付の列は DATE 型（時刻を持たない）なので、今は時刻で結果が変わる処理はありません。DB（MySQL）の時刻は UTC のままです

## 出典・ライセンス

このリポジトリのコードは [MIT License](LICENSE) です。

使うデータは次のとおりです。MIT License は、このデータには当てはまりません。

- 出典：「[アドレス・ベース・レジストリ](https://www.digital.go.jp/policies/base_registry_address)」（デジタル庁）
- 利用規約：[公共データ利用規約（第1.0版）（PDL1.0）](https://www.digital.go.jp/policies/base_registry_address_tos)
- データそのものはリポジトリに含めていません。DB と Elasticsearch の中身は、[abr-batch](https://github.com/yamafifa/abr-batch) でこのデータを手元で加工して入れたものです
- README に載せた件数・計測結果・例は、このデータをもとに yamafifa が作成したものです
