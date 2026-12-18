> **Dil:** [English](README.md) | **Türkçe**

# ProblemKit

[![CI](https://github.com/yilmazmurad/problemkit/actions/workflows/ci.yml/badge.svg)](https://github.com/yilmazmurad/problemkit/actions/workflows/ci.yml)
[![Lisans: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

Modern PHP 8.3+ için **RFC 9457 HTTP API Problem Details** (RFC 7807'nin yerini alan güncel standart) kütüphanesi.

ProblemKit; değişmez (immutable) `Problem` değer nesnesi, çift yönlü `application/problem+json` ve `application/problem+xml` serileştirme/ayrıştırma, yapılandırılmış doğrulama hataları, `Accept` içerik müzakeresi, güvenli istisna eşleme ve framework bağımsız PSR-7 / PSR-15 HTTP entegrasyonu sunar.

## Özellikler

- **Değişmez `Problem` değer nesnesi** — RFC 9457 standart alanları (`type`, `status`, `title`, `detail`, `instance`), özel uzantı alanları, otomatik `about:blank` HTTP durum başlıkları ve akıcı `with*` metotları.
- **Hazır HTTP hata fabrikaları** — `badRequest`, `unauthorized`, `forbidden`, `notFound`, `methodNotAllowed`, `conflict`, `unprocessableEntity`, `tooManyRequests`, `internalServerError`, `serviceUnavailable`.
- **Yapılandırılmış doğrulama hataları** — RFC 6901 JSON Pointer kaçış desteğiyle `FieldError` (`FieldError::forField()` ve `FieldError::forPointer()`).
- **JSON ve XML serileştirme / ayrıştırma** — `application/problem+json` ve RFC 9457 Ek A `application/problem+xml` (`urn:ietf:rfc:7807`) desteği, XXE/DOCTYPE koruması ile birlikte.
- **`Accept` içerik müzakeresi** — `q` ağırlığı ve özgüllük (specificity) kurallarına göre `application/problem+json` ile `application/problem+xml` arasında otomatik seçim.
- **Güvenli `ExceptionMapper`** — `ProblemConvertible` arayüzünü uygulayan ve kayıtlı istisna sınıflarını `Problem` nesnesine çevirir; üretim ortamında iç hata ayrıntılarını gizler, yalnızca `debug: true` iken temizlenmiş hata ayıklama bilgisi ekler.
- **PSR-7 ve PSR-15 entegrasyonu** — `ProblemResponseFactory` (`Content-Type`, `Vary: Accept`, `Content-Language`, `Retry-After` ve `Allow` başlıklarını otomatik ayarlar) ve `ProblemDetailsMiddleware`.
- **Framework bağımsız** — yalnızca PSR HTTP arayüzlerine (`psr/http-message`, `psr/http-factory`, `psr/http-server-middleware`) ve PHP'nin yerleşik eklentilerine dayanır.

## Gereksinimler

- PHP 8.3 veya 8.4
- Eklentiler: `json`, `dom`, `libxml`

## Kurulum

Composer üzerinden doğrudan GitHub deposundan kurmak için `composer.json` dosyanıza VCS deposunu ekleyin:

```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "https://github.com/yilmazmurad/problemkit"
        }
    ],
    "require": {
        "yilmazmurad/problemkit": "^1.0"
    }
}
```

Ardından şu komutu çalıştırın:

```bash
composer update yilmazmurad/problemkit
```

## Kullanım

### Problem Nesnesi Oluşturma

```php
<?php

use YilmazMurad\ProblemKit\FieldError;
use YilmazMurad\ProblemKit\Problem;
use YilmazMurad\ProblemKit\ProblemSerializer;

// Uzantı alanlarıyla özel problem türü (RFC 9457 §3.1)
$problem = Problem::create(
    type: 'https://example.com/probs/out-of-credit',
    status: 403,
    title: 'You do not have enough credit.',
    detail: 'Your current balance is 30, but that costs 50.',
    instance: '/account/12345/msgs/abc',
    extensions: [
        'balance' => 30,
        'accounts' => ['/account/12345', '/account/67890'],
    ],
);

$serializer = new ProblemSerializer();
echo $serializer->toJson($problem, pretty: true);
echo $serializer->toXml($problem, pretty: true);

// Yapılandırılmış 422 doğrulama hataları
$validationProblem = Problem::unprocessableEntity(
    detail: 'İstek parametreleri doğrulanamadı.',
    errors: [
        FieldError::forPointer('/age', 'pozitif bir tam sayı olmalıdır'),
        FieldError::forField('profile.email', 'geçerli bir e-posta adresi olmalıdır', 'invalid_email'),
    ],
);
```

### JSON ve XML Yanıtlarını Ayrıştırma

```php
<?php

use YilmazMurad\ProblemKit\ProblemParser;

$parser = new ProblemParser();

$fromJson = $parser->fromJson($jsonBody);
$fromXml  = $parser->fromXml($xmlBody);
```

### PSR-15 Middleware ve İstisna Eşleme

```php
<?php

use Nyholm\Psr7\Factory\Psr17Factory;
use YilmazMurad\ProblemKit\ExceptionMapper;
use YilmazMurad\ProblemKit\Http\ProblemDetailsMiddleware;
use YilmazMurad\ProblemKit\Http\ProblemResponseFactory;
use YilmazMurad\ProblemKit\Problem;

$psr17 = new Psr17Factory();

$mapper = (new ExceptionMapper(
    debug: false,
    defaultDetail: 'Beklenmeyen bir hata oluştu.',
))->register(
    DomainException::class,
    static fn (DomainException $e): Problem => Problem::unprocessableEntity($e->getMessage()),
);

$middleware = new ProblemDetailsMiddleware(
    responseFactory: new ProblemResponseFactory($psr17, $psr17, contentLanguage: 'tr'),
    exceptionMapper: $mapper,
    onError: static function (Throwable $e, $request, Problem $problem): void {
        // İstisnayı PSR-3 logger ile kaydedin
    },
);
```

`ProblemConvertible` arayüzünü uygulayan herhangi bir istisna (yerleşik `ProblemException` dahil) doğrudan kendi `Problem` temsiline dönüştürülür.

## Testleri ve Statik Analizi Çalıştırma

```bash
composer install
composer test     # PHPUnit
composer analyse  # PHPStan (max seviyesi + strict-rules)
composer check    # Hem PHPStan hem PHPUnit
```

## Lisans

MIT — bkz. [LICENSE](LICENSE).
