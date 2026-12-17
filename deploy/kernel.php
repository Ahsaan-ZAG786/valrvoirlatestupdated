<?php

// Isolated CLI integration check. Never load a real environment or cached config.
use App\Models\AdminUser;
use App\Models\Order;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli' && !extension_loaded('wasm_memory_storage')) {
    exit(1);
}
chdir(dirname(__DIR__));
if (file_exists('.env') || file_exists('bootstrap/cache/config.php')) {
    exit(1);
}
foreach ([
    'APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'APP_URL' => 'https://localhost',
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'CUSTOMER_INDEX_KEY' => bin2hex(random_bytes(32)),
    'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'DB_URL' => '', 'CACHE_STORE' => 'array',
    'SESSION_DRIVER' => 'database', 'SESSION_ENCRYPT' => 'true', 'SESSION_SECURE_COOKIE' => 'true', 'LOG_CHANNEL' => 'null',
] as $name => $value) {
    $_SERVER[$name] = $_ENV[$name] = $value;
}
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$console = $app->make(ConsoleKernel::class);
$console->bootstrap();
function checkResult(bool $ok): void
{
    if (!$ok) {
        throw new RuntimeException('Kernel smoke check failed');
    }
}
checkResult(DB::connection()->getDriverName() === 'sqlite' && DB::connection()->getDatabaseName() === ':memory:');
checkResult($console->call('migrate', ['--force' => true]) === 0);
$http = $app->make(Kernel::class);
$jar = [];
$hit = function (string $path, int $expected, ?array $data = null) use ($http, &$jar) {
    auth()->forgetGuards();
    $request = Request::create($path, is_null($data) ? 'GET' : 'POST', $data ?? [], $jar, [], ['HTTPS' => 'on', 'HTTP_ACCEPT' => 'application/json']);
    $response = $http->handle($request);
    foreach ($response->headers->getCookies() as $cookie) {
        $jar[$cookie->getName()] = $cookie->getValue();
    }
    echo $path.':'.$response->getStatusCode().PHP_EOL;
    checkResult($response->getStatusCode() === $expected);
    if (str_starts_with($path, '/admin') || $path === '/api/store/checkout') {
        checkResult($response->headers->hasCacheControlDirective('no-store') && str_contains($response->headers->get('X-Robots-Tag'), 'noindex'));
    }

    return $response->getContent();
};
$hit('/', 200);
$hit('/api/store/catalog', 200);
$hit('/admin/orders', 401);
$hit('/api/store/checkout', 422, []);
$product = DB::table('products')->insertGetId(['title' => 'Sample', 'handle' => 'sample', 'status' => 'ACTIVE']);
$variant = DB::table('variants')->insertGetId(['product_id' => $product, 'title' => 'Small', 'stock' => 10, 'price_pence' => 200]);
$payload = [
    'name' => 'Sample Guest', 'email' => 'guest@example.test',
    'shipping' => ['line1' => 'Example Lane', 'city' => 'London', 'postcode' => 'SW1A 1AA'],
    'items' => [['variantId' => $variant, 'quantity' => 2]],
    'cvv' => 'REJECTED_DATA', 'pan' => 'REJECTED_DATA', 'pin' => 'REJECTED_DATA',
];
$hit('/api/store/products/sample', 200);
foreach (['guest-one', 'guest-two'] as $key) {
    $hit('/api/store/checkout', 201, $payload + ['idempotencyKey' => $key]);
}
$hit('/api/store/checkout', 200, $payload + ['idempotencyKey' => 'guest-one']);
checkResult(Order::count() === 2 && DB::table('order_number_counters')->value('last_number') == 2);
[$first, $second] = Order::orderBy('number')->get();
checkResult($first->number == 1 && $second->number == 2);
checkResult($first->shipping_address['sealed'] !== $second->shipping_address['sealed']);
checkResult(!str_contains(json_encode($first), 'Example Lane'));
$password = bin2hex(random_bytes(24));
$user = AdminUser::create(['name' => 'Test', 'email' => 'staff@example.test', 'role' => 'STAFF', 'active' => true, 'password' => bcrypt($password)]);
$hit('/login', 419, []);
preg_match('/name="_token" value="([^"]+)/', $hit('/login', 200), $matches);
$hit('/login', 302, ['_token' => $matches[1], 'email' => $user->email, 'password' => $password]);
$hit('/admin/orders/1', 403);
$user->update(['role' => 'ADMIN']);
checkResult(!str_contains($hit('/admin/orders', 200), 'Example Lane'));
checkResult(str_contains($hit('/admin/orders/1', 200), 'Example Lane'));
$first->update(['shipping_address' => ['v' => 1, 'sealed' => 'invalid']]);
$hit('/admin/orders/1', 503);
echo "Kernel checks passed\n";
