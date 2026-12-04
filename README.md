# paycardsmv — платёжный шлюз для skinportfun.com

Плагин WooCommerce для оплаты картой и через СБП по APPEX Universal API (`payment/init`) на [skinportfun.com](https://skinportfun.com/). Мультивалюта KZT/EUR/USD/RUB. Подписи в этом кабинете — **MD5** (не HMAC-SHA256 из публичных примеров PDF).

Корень репозитория — это и есть плагин: на сервере он лежит в `wp-content/plugins/paycardsmv/`, главный файл `paycardsmv.php`. Обновляется через [Git Updater](https://git-updater.com/).

Секреты шлюза (`secret_1_*`, `secret_2_*`, URL шлюза, счета) хранятся в настройках WooCommerce на сервере (опция `woocommerce_mygate_settings`), **не** в репозитории, и не зависят от папки плагина.

## Структура

```text
paycardsmv.php                  # плагин
languages/paycardsmv-ru_RU.po   # русский перевод (Loco Translate)
paymentsvm.png
.github/workflows/release.yml   # тег + релиз с paycardsmv.zip на каждую новую версию
```

`.github/` исключён из архива плагина через `.gitattributes` (`export-ignore`).

## Выпуск новой версии

1. Правка в `paycardsmv.php`, поднять `Version:` в заголовке.
2. Push в `main`. Workflow `Release` проверяет `php -l`, создаёт тег, равный версии (например `1.3.2`), и релиз с `paycardsmv.zip` (верхняя папка `paycardsmv/`).
3. Git Updater на сайте видит новую версию в течение ~12 часов (или сразу по «Обновить кэш» в настройках Git Updater) и предлагает обновление на странице «Плагины».

Тег обязан совпадать с `Version:`: Git Updater скачивает самый новый тег, а сравнивает версию из `main`. Теги вручную не создаём — это делает workflow.

Откат: в настройках Git Updater включить переключение веток; на странице «Плагины» у плагина появится выбор тега. Либо скачать `paycardsmv.zip` нужной версии со страницы Releases и загрузить через «Плагины → Добавить новый → Загрузить» с заменой текущего.

## Настройка шлюза

1. **WooCommerce → Настройки → Платежи → mygate** — URL `…/api/payment/init`, счета и ключи из кабинета шлюза.
2. На checkout обязательны **email и телефон** (иначе шлюз отвечает `311`).
3. В кабинете шлюза (отдельно для тестового и боевого аккаунта):
   - checkURL: `https://skinportfun.com/wc-api/mygate_check`
   - payURL: `https://skinportfun.com/wc-api/mygate_pay`
   - URL возврата: страница WordPress с шорткодами `[mygate_return_success]` и `[mygate_return_error]`.
4. Способ оплаты (карта / СБП) выбирается на странице оформления заказа; СБП показывается только для RUB и при заполненных `account_SBP` и ключах SBP.
5. Переводы: `languages/paycardsmv-ru_RU.po`, редактируются через Loco Translate.
6. Диагностика: **WooCommerce → mygate: тест**
   - **Probe payment/init + curl** — исходящий запрос на URL шлюза и готовая команда `curl` (заказ не меняется).
   - Тест checkURL/payURL — входящие колбэки.
   - Лог (`paycardsmv-debug.log`) пишется только при включённом «Режиме отладки»; перед каждым init пишется тег `init_request` с полем `curl`.

Родственный плагин для prooqu.kz: [prooqu-paycardsmv](https://github.com/StBlacky/prooqu-paycardsmv).
