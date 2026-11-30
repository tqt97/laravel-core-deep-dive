# Nguồn tham khảo

Ưu tiên tài liệu chính thức và source đúng tag Laravel của ứng dụng. Laravel 13.44.1 là baseline repo đã đối chiếu ngày 29-11-2026; `/13.x/` là tài liệu rolling nên kiểm tra lại khi cập nhật framework. Xem [ma trận phiên bản](VERSION_MATRIX.md) để biết phạm vi và security baseline.

Đối chiếu changelog Framework theo tháng để phát hiện API mới/correction sau khi tài liệu từng trang được viết: [Laravel Framework changelog](https://laravel.com/framework/docs/changelog) · [release tags](https://github.com/laravel/framework/releases). Changelog có thể mô tả tính năng package cùng framework; xác minh package version/điều kiện hỗ trợ riêng trước khi dùng.

Đối với lỗ hổng, dùng advisory gốc và patched version thay vì suy từ changelog: [Laravel Framework Security Advisories](https://github.com/laravel/framework/security/advisories). Repo giữ một baseline có ngày trong [version matrix](VERSION_MATRIX.md); nó không thay Composer audit cho ứng dụng cụ thể.

## Laravel 13.x

- [Release notes và PHP support](https://laravel.com/docs/13.x/releases#support-policy) · [Upgrade guide 13.x](https://laravel.com/docs/13.x/upgrade) · [Application source 13.x](https://github.com/laravel/framework/blob/13.x/src/Illuminate/Foundation/Application.php)
- [Framework release v13.44.1 đã pin](https://github.com/laravel/framework/releases/tag/v13.44.1) · [Framework releases mới hơn](https://github.com/laravel/framework/releases) (đối chiếu lại trước khi cập nhật baseline)
- [Lifecycle](https://laravel.com/docs/13.x/lifecycle) · [Service Container](https://laravel.com/docs/13.x/container) · [Providers](https://laravel.com/docs/13.x/providers)
- [Facades](https://laravel.com/docs/13.x/facades) · [Contracts](https://laravel.com/docs/13.x/contracts) · [Pipeline helper](https://laravel.com/docs/13.x/helpers#pipeline) · [Events](https://laravel.com/docs/13.x/events)
- [Routing](https://laravel.com/docs/13.x/routing) · [Middleware](https://laravel.com/docs/13.x/middleware) · [Errors](https://laravel.com/docs/13.x/errors)
- [Eloquent](https://laravel.com/docs/13.x/eloquent) · [Mutators/casts](https://laravel.com/docs/13.x/eloquent-mutators) · [Query Builder](https://laravel.com/docs/13.x/queries) · [Relationships](https://laravel.com/docs/13.x/eloquent-relationships) · [Database](https://laravel.com/docs/13.x/database) · [Migrations](https://laravel.com/docs/13.x/migrations)
- [Authentication](https://laravel.com/docs/13.x/authentication) · [Authorization](https://laravel.com/docs/13.x/authorization) · [HTTP Session](https://laravel.com/docs/13.x/session) · [CSRF](https://laravel.com/docs/13.x/csrf) · [Encryption](https://laravel.com/docs/13.x/encryption) · [Hashing](https://laravel.com/docs/13.x/hashing)
- [Notifications](https://laravel.com/docs/13.x/notifications) · [Queues](https://laravel.com/docs/13.x/queues) · [Cache](https://laravel.com/docs/13.x/cache) · [File Storage](https://laravel.com/docs/13.x/filesystem)
- [Mail](https://laravel.com/docs/13.x/mail) · [Scheduling](https://laravel.com/docs/13.x/scheduling) · [Concurrency](https://laravel.com/docs/13.x/concurrency) · [Artisan](https://laravel.com/docs/13.x/artisan)
- [Context](https://laravel.com/docs/13.x/context) · [Processes](https://laravel.com/docs/13.x/processes)
- [Broadcasting](https://laravel.com/docs/13.x/broadcasting) · [Configuration](https://laravel.com/docs/13.x/configuration) · [Logging](https://laravel.com/docs/13.x/logging)
- [Localization](https://laravel.com/docs/13.x/localization) · [Strings](https://laravel.com/docs/13.x/strings) · [Helpers](https://laravel.com/docs/13.x/helpers)
- [Views](https://laravel.com/docs/13.x/views) · [Blade Templates](https://laravel.com/docs/13.x/blade)
- [Image Manipulation](https://laravel.com/docs/13.x/images) · [Email Verification](https://laravel.com/docs/13.x/verification) · [Password Reset](https://laravel.com/docs/13.x/passwords)
- [Database Seeding](https://laravel.com/docs/13.x/seeding) · [Eloquent Factories](https://laravel.com/docs/13.x/eloquent-factories)
- [Pagination](https://laravel.com/docs/13.x/pagination) · [Deployment](https://laravel.com/docs/13.x/deployment)
- [Laravel AI SDK](https://laravel.com/docs/13.x/ai-sdk)
- [Precognition](https://laravel.com/docs/13.x/precognition) · [Pennant](https://laravel.com/docs/13.x/pennant) · [Sanctum](https://laravel.com/docs/13.x/sanctum) · [Scout](https://laravel.com/docs/13.x/scout)
- [Socialite](https://laravel.com/docs/13.x/socialite) · [Passport](https://laravel.com/docs/13.x/passport) · [Horizon](https://laravel.com/docs/13.x/horizon) · [Octane](https://laravel.com/docs/13.x/octane)
- [Cashier Stripe](https://laravel.com/docs/13.x/billing) · [Cashier Paddle](https://laravel.com/docs/13.x/cashier-paddle) · [Fortify](https://laravel.com/docs/13.x/fortify) · [Reverb](https://laravel.com/docs/13.x/reverb)
- [Pulse](https://laravel.com/docs/13.x/pulse) · [Telescope](https://laravel.com/docs/13.x/telescope) · [MCP](https://laravel.com/docs/13.x/mcp) · [Boost](https://laravel.com/docs/13.x/boost) · [Package Development](https://laravel.com/docs/13.x/packages)
- [Eloquent API Resources and JSON:API](https://laravel.com/docs/13.x/eloquent-resources)
- [Laravel MongoDB integration (maintained by MongoDB)](https://www.mongodb.com/docs/drivers/php/laravel-mongodb/current/) · [Feature compatibility](https://www.mongodb.com/docs/drivers/php/laravel-mongodb/current/feature-compatibility/) · [Transactions](https://www.mongodb.com/docs/drivers/php/laravel-mongodb/current/interact-data/transactions/)
- [Testing](https://laravel.com/docs/13.x/testing) · [HTTP Tests](https://laravel.com/docs/13.x/http-tests) · [Database Testing](https://laravel.com/docs/13.x/database-testing) · [Mocking](https://laravel.com/docs/13.x/mocking)
- [Filesystem](https://laravel.com/docs/13.x/filesystem) · [Validation](https://laravel.com/docs/13.x/validation) · [Database transactions](https://laravel.com/docs/13.x/database#database-transactions) (dùng cho lab upload, webhook và migration)
- [Rate Limiting](https://laravel.com/docs/13.x/rate-limiting) · [URL signing](https://laravel.com/docs/13.x/urls#signed-urls) · [CSRF / request forgery](https://laravel.com/docs/13.x/csrf)
- [HTTP Responses](https://laravel.com/docs/13.x/responses) · [Redirects](https://laravel.com/docs/13.x/redirects) · [URLs](https://laravel.com/docs/13.x/urls) · [Redis](https://laravel.com/docs/13.x/redis) · [Laravel Prompts](https://laravel.com/docs/13.x/prompts)
- [Vite](https://laravel.com/docs/13.x/vite) · [Inertia](https://inertiajs.com/) · [Livewire](https://livewire.laravel.com/docs) · [Folio](https://laravel.com/docs/13.x/folio) · [Deployment](https://laravel.com/docs/13.x/deployment)
- [Sail](https://laravel.com/docs/13.x/sail) · [Tinker](https://laravel.com/docs/13.x/artisan#tinker) · [Pint](https://laravel.com/docs/13.x/pint) · [Dusk](https://laravel.com/docs/13.x/dusk) · [Envoy](https://laravel.com/docs/13.x/envoy) · [Scout](https://laravel.com/docs/13.x/scout)
- [Eloquent Resources](https://laravel.com/docs/13.x/eloquent-resources) · [Fortify](https://laravel.com/docs/13.x/fortify) · [Passport](https://laravel.com/docs/13.x/passport) · [Folio](https://laravel.com/docs/13.x/folio) · [Database connections](https://laravel.com/docs/13.x/database#using-multiple-database-connections)
- [Configuration](https://laravel.com/docs/13.x/configuration) · [Maintenance Mode](https://laravel.com/docs/13.x/configuration#maintenance-mode) · [Model Pruning](https://laravel.com/docs/13.x/eloquent#pruning-models) · [Task Scheduling](https://laravel.com/docs/13.x/scheduling) · [Performance](https://laravel.com/docs/13.x/deployment#optimization)
- [Upgrade Guide](https://laravel.com/docs/13.x/upgrade) · [Starter Kits](https://laravel.com/docs/13.x/starter-kits) · [Security](https://laravel.com/docs/13.x/security) · [Rate Limiting](https://laravel.com/docs/13.x/rate-limiting)
- [PHP Reflection](https://www.php.net/manual/en/book.reflection.php) · [PHP Attributes](https://www.php.net/manual/en/language.attributes.php) · [PHP Generators](https://www.php.net/manual/en/language.generators.overview.php) · [Composer autoload](https://getcomposer.org/doc/01-basic-usage.md#autoloading)

## Laravel 12.x — tham chiếu tương thích

- [Release notes](https://laravel.com/docs/12.x/releases) · [Eloquent](https://laravel.com/docs/12.x/eloquent) · [Query Builder](https://laravel.com/docs/12.x/queries)
- [Relationships](https://laravel.com/docs/12.x/eloquent-relationships) · [Database](https://laravel.com/docs/12.x/database) · [Container](https://laravel.com/docs/12.x/container) · [Providers](https://laravel.com/docs/12.x/providers)
- [Laravel Framework source](https://github.com/laravel/framework)
- [Laravel API documentation](https://api.laravel.com/)

Khi ghi source path, pin link/tag theo project, ví dụ `12.x` hoặc commit/tag cụ thể; tránh dẫn `master` như bằng chứng cho ứng dụng đang chạy bản khác.

Xem [ma trận phiên bản trong repo](VERSION_MATRIX.md) để biết ngày kiểm tra, PHP compatibility và cách pin source.
