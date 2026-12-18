<?php
namespace Dayakesht\Controllers;

use Dayakesht\Core\Auth;
use Dayakesht\Core\Jalali;
use Dayakesht\Services\AuditService;
use Dayakesht\Services\InvoiceService;

final class ProductController extends Controller
{
    public function index(): void
    {
        $q = trim((string) ($_GET['q'] ?? ''));
        $params = [];
        $where = '1=1';
        if ($q !== '') {
            $where = '(p.name LIKE ? OR p.code LIKE ? OR p.brand LIKE ?)';
            $params = ["%$q%", "%$q%", "%$q%"];
        }
        $products = $this->db()->select("SELECT p.*, c.name category_name, COUNT(v.id) variant_count FROM products p LEFT JOIN product_categories c ON c.id=p.category_id LEFT JOIN product_variants v ON v.product_id=p.id WHERE $where GROUP BY p.id ORDER BY p.id DESC LIMIT 200", $params);
        $this->view('products/index', ['title' => 'محصولات و قیمت‌گذاری', 'products' => $products, 'categories' => $this->categories(), 'q' => $q]);
    }

    public function create(): void
    {
        $this->view('products/form', ['title' => 'محصول جدید', 'product' => null, 'categories' => $this->categories(), 'parties' => $this->manufacturers()]);
    }

    public function store(): void
    {
        $data = $this->productData();
        $id = $this->db()->insert('products', $data + ['created_by' => Auth::id(), 'created_at' => now()]);
        (new AuditService())->log('create', 'product', $id, null, $data, 'ایجاد محصول');
        $this->success('محصول ثبت شد. اکنون بسته‌بندی و قیمت را اضافه کنید.', 'products/' . $id);
    }

    public function show(int $id): void
    {
        $product = $this->db()->one('SELECT p.*, c.name category_name FROM products p LEFT JOIN product_categories c ON c.id=p.category_id WHERE p.id=?', [$id]);
        if (!$product) redirect('products');
        $variants = $this->db()->select('SELECT v.*, u.name unit_name FROM product_variants v JOIN units u ON u.id=v.unit_id WHERE v.product_id=? ORDER BY v.id', [$id]);
        $prices = $this->db()->select('SELECT pp.*, v.title variant_title, pl.name list_name FROM product_prices pp JOIN product_variants v ON v.id=pp.variant_id JOIN price_lists pl ON pl.id=pp.price_list_id WHERE v.product_id=? ORDER BY pp.starts_on DESC, pp.id DESC LIMIT 100', [$id]);
        $costs = $this->db()->select('SELECT pc.*, v.title variant_title FROM product_cost_history pc JOIN product_variants v ON v.id=pc.variant_id WHERE v.product_id=? ORDER BY pc.effective_on DESC, pc.id DESC LIMIT 100', [$id]);
        $this->view('products/show', [
            'title' => $product['name'], 'product' => $product, 'variants' => $variants, 'prices' => $prices,
            'costs' => $costs, 'units' => $this->db()->select('SELECT * FROM units ORDER BY id'),
            'priceLists' => $this->db()->select('SELECT * FROM price_lists WHERE is_active=1 ORDER BY id'),
        ]);
    }

    public function edit(int $id): void
    {
        $product = $this->db()->one('SELECT * FROM products WHERE id=?', [$id]);
        if (!$product) redirect('products');
        $this->view('products/form', ['title' => 'ویرایش محصول', 'product' => $product, 'categories' => $this->categories(), 'parties' => $this->manufacturers()]);
    }

    public function update(int $id): void
    {
        $data = $this->productData();
        $old = $this->db()->one('SELECT * FROM products WHERE id=?', [$id]);
        $this->db()->update('products', $data + ['updated_at' => now()], 'id=?', [$id]);
        (new AuditService())->log('update', 'product', $id, $old, $data, 'ویرایش محصول');
        $this->success('محصول به‌روزرسانی شد.', 'products/' . $id);
    }

    public function storeVariant(int $id): void
    {
        $unitId = (int) ($_POST['unit_id'] ?? 0);
        $sku = trim((string) ($_POST['sku'] ?? ''));
        $title = trim((string) ($_POST['title'] ?? ''));
        if (!$unitId || $sku === '' || $title === '') $this->fail('مشخصات بسته‌بندی کامل نیست.', 'products/' . $id);
        $variantId = $this->db()->insert('product_variants', [
            'product_id' => $id, 'unit_id' => $unitId, 'sku' => $sku, 'title' => $title,
            'package_size' => $_POST['package_size'] !== '' ? (float) en_number($_POST['package_size']) : null,
            'is_active' => 1, 'created_at' => now(),
        ]);
        (new AuditService())->log('create', 'product_variant', $variantId, null, $_POST, 'افزودن بسته‌بندی');
        $this->success('بسته‌بندی اضافه شد.', 'products/' . $id);
    }

    public function storePrice(int $id): void
    {
        $variantId = (int) ($_POST['variant_id'] ?? 0);
        try { $price = to_rial($_POST['price'] ?? 0); }
        catch (\InvalidArgumentException|\OverflowException $e) { $this->fail($e->getMessage(), 'products/' . $id); }
        $startsOn = date_only(Jalali::parse($_POST['starts_on'] ?? '')) ?: today();
        $endsOn = date_only(Jalali::parse($_POST['ends_on'] ?? ''));
        if (!$variantId || $price <= 0 || ($endsOn && $endsOn < $startsOn)) $this->fail('اطلاعات قیمت معتبر نیست.', 'products/' . $id);
        $priceId = $this->db()->insert('product_prices', [
            'variant_id' => $variantId, 'price_list_id' => (int) $_POST['price_list_id'], 'price' => $price,
            'starts_on' => $startsOn, 'ends_on' => $endsOn, 'created_by' => Auth::id(), 'created_at' => now(),
        ]);
        (new AuditService())->log('create', 'product_price', $priceId, null, $_POST, 'ثبت قیمت جدید');
        $this->success('قیمت با تاریخ اعتبار ثبت شد؛ فاکتورهای قبلی تغییر نمی‌کنند.', 'products/' . $id);
    }

    public function storeCost(int $id): void
    {
        try { $cost = to_rial($_POST['cost'] ?? 0); }
        catch (\InvalidArgumentException|\OverflowException $e) { $this->fail($e->getMessage(), 'products/' . $id); }
        if ($cost < 0 || empty($_POST['variant_id'])) $this->fail('بهای تمام‌شده معتبر نیست.', 'products/' . $id);
        $costId = $this->db()->insert('product_cost_history', [
            'variant_id' => (int) $_POST['variant_id'], 'cost' => $cost,
            'effective_on' => date_only(Jalali::parse($_POST['effective_on'] ?? '')) ?: today(),
            'notes' => $_POST['notes'] ?: null, 'created_by' => Auth::id(), 'created_at' => now(),
        ]);
        (new AuditService())->log('create', 'product_cost', $costId, null, $_POST, 'ثبت بهای تمام‌شده');
        $this->success('بهای تمام‌شده ثبت شد.', 'products/' . $id);
    }

    public function storeCategory(): void
    {
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '') $this->fail('نام دسته‌بندی الزامی است.', 'products');
        $slug = 'cat-' . date('YmdHis') . '-' . random_int(100, 999);
        $this->db()->insert('product_categories', ['name' => $name, 'slug' => $slug, 'is_active' => 1]);
        $this->success('دسته‌بندی اضافه شد.', 'products');
    }

    public function price(int $variantId): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $partyId = (int) ($_GET['party_id'] ?? 0);
        $service = new InvoiceService();
        echo json_encode([
            'price' => money_input($service->effectivePrice($variantId, $partyId, today())),
            'price_rial' => $service->effectivePrice($variantId, $partyId, today()),
            'cost_rial' => $service->effectiveCost($variantId, today()),
        ]);
        exit;
    }

    private function productData(): array
    {
        $name = trim((string) ($_POST['name'] ?? ''));
        $code = trim((string) ($_POST['code'] ?? ''));
        if ($name === '' || $code === '') $this->fail('نام و کد محصول الزامی است.', 'products/create');
        return [
            'category_id' => $_POST['category_id'] ?: null, 'code' => $code, 'name' => $name,
            'brand' => $_POST['brand'] ?: null, 'manufacturer_party_id' => $_POST['manufacturer_party_id'] ?: null,
            'description' => $_POST['description'] ?: null, 'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
    }

    private function categories(): array
    {
        return $this->db()->select('SELECT * FROM product_categories WHERE is_active=1 ORDER BY name');
    }

    private function manufacturers(): array
    {
        return $this->db()->select("SELECT p.id, p.display_name FROM parties p JOIN party_roles pr ON pr.party_id=p.id WHERE pr.role_code IN ('supplier','service_provider') ORDER BY p.display_name");
    }
}
