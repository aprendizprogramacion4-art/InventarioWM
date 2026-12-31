<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class WorkspaceNavigationTest extends TestCase
{
    use RefreshDatabase;

    private function workspace(): string
    {
        $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin']);
        $category = Category::create(['name' => 'Pruebas']);
        Product::create([
            'name' => 'Papel tamaño carta',
            'category' => $category->name,
            'category_id' => $category->id,
            'stock' => 3,
            'minimum_stock' => 5,
            'buy_price' => 200,
            'sale_price' => 300,
        ]);

        return $this->get(route('dashboard'))->assertOk()->getContent();
    }

    public function test_workspace_loads_current_navigation_assets_directly(): void
    {
        $html = $this->workspace();

        foreach (['css/interface.css', 'css/navigation.css', 'js/workspace-navigation.js', 'js/workspace-profile.js', 'js/workspace-theme.js'] as $path) {
            $url = asset($path).'?v='.hash_file('crc32b', public_path($path));
            $this->assertSame(1, substr_count($html, $url), $path);
        }

        $this->assertStringNotContainsString('navigation.css', file_get_contents(resource_path('css/app.css')));
    }

    public function test_login_starts_with_a_masked_password_and_supports_an_explicit_toggle(): void
    {
        $response = $this->get(route('login'))->assertOk();
        $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $this->assertSame('password', $document->getElementById('login-password')->getAttribute('type'));
        $toggle = $document->querySelector('button[data-password-toggle]');
        $this->assertSame('login-password', $toggle->getAttribute('aria-controls'));
        $this->assertSame('button', $toggle->getAttribute('type'));
        $this->assertSame('false', $toggle->getAttribute('aria-pressed'));
    }

    public function test_filters_open_only_for_selected_fields_and_keep_their_values(): void
    {
        $this->workspace();
        foreach ([
            'movements.index' => ['type' => 'entry'],
            'purchases.index' => ['reference' => 'Orden'],
            'supplier-deliveries.index' => ['search' => 'Caja'],
            'product-audits.index' => ['search' => 'Papel'],
        ] as $route => $filters) {
            $page = $this->get(route($route, ['page' => 1]))->assertOk();
            $html = HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR);
            $this->assertFalse($html->querySelector('details.filter-panel')->hasAttribute('open'), $route);

            $page = $this->get(route($route, $filters))->assertOk()->assertSee('1 filtro activo');
            $html = HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR);
            $panel = $html->querySelector('details.filter-panel[open]');
            $this->assertNotNull($panel, $route);
            $field = $panel->querySelector('[name="'.array_key_first($filters).'"]');
            $this->assertSame(reset($filters), ($field->querySelector('option[selected]') ?? $field)->getAttribute('value'));
        }
    }

    public function test_action_buttons_preserve_destinations_and_catalog_filters(): void
    {
        $this->workspace();
        $filters = ['search' => 'Papel', 'availability' => 'low'];
        $product = Product::sole();

        foreach ([
            [route('dashboard', $filters), [
                'Riesgo de agotamiento a 7 días' => route('workspace.notifications', ['priority' => 'risk']),
                'Centro de notificaciones y reposición' => route('workspace.notifications'),
                'Pegar varios productos desde Excel' => route('products.import'),
                'Ver lista' => route('dashboard', ['availability' => 'low']).'#productos',
                'Quitar filtros' => route('dashboard').'#productos',
                $product->name => route('products.show', ['product' => $product] + $filters),
                'Editar' => route('products.edit', ['product' => $product] + $filters),
                'Ver historial' => route('movements.index', ['product_id' => $product->id]),
            ]],
            [route('reports.index'), ['Comparar movimientos por mes' => route('reports.monthly')]],
            [route('settings.edit'), ['Administrar copias de seguridad' => route('backups.index')]],
        ] as [$url, $expected]) {
            $html = $this->get($url)->assertOk()->getContent();
            $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
            $buttons = [];
            foreach ($document->querySelectorAll('a.button') as $button) {
                $buttons[trim($button->textContent)] = $button->getAttribute('href');
            }
            foreach ($expected as $label => $destination) {
                $this->assertSame($destination, $buttons[$label] ?? null, $label);
            }
        }
    }

    public function test_saved_sidebar_width_is_in_the_html_before_scripts_run(): void
    {
        $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin']);
        $this->withUnencryptedCookie('wm_sidebar', 'compact');

        foreach (['dashboard', 'movements.index', 'stock-count.index', 'reports.index'] as $page) {
            $this->get(route($page))->assertOk()
                ->assertSee('class="workspace-compact"', false)
                ->assertSee('data-sidebar-saved', false)
                ->assertSee('aria-expanded="false" aria-label="Expandir menú"', false);
        }

        foreach (['expanded', 'invalid'] as $mode) {
            $this->withUnencryptedCookie('wm_sidebar', $mode)->get(route('dashboard'))
                ->assertDontSee('class="workspace-compact"', false)
                ->assertSee('aria-expanded="true" aria-label="Contraer menú"', false);
        }
    }

    public function test_dashboard_alerts_cover_the_whole_catalog_and_refresh_after_stock_changes(): void
    {
        $this->workspace();
        $dashboard = $this->get(route('dashboard', ['availability' => 'available']))->assertOk();
        $alerts = $this->getJson(route('workspace.alerts'))->assertOk()
            ->assertJsonPath('alerts.0.detail', '1 en total · 0 agotados')
            ->json('alerts');
        $dashboard->assertViewHas('initialAlerts', $alerts);

        Product::sole()->update(['stock' => 6]);
        $this->getJson(route('workspace.alerts'))->assertExactJson(['alerts' => []]);
        $this->get(route('dashboard'))->assertSee('data-initial-alerts="[]"', false);
        $this->get(route('movements.index'))->assertOk()->assertDontSee('data-initial-alerts', false);
    }

    private function chromeBinary(): string
    {
        $configured = getenv('CHROME_BIN');
        if ($configured !== false && $configured !== '') {
            $this->assertTrue(is_file($configured) && is_executable($configured), 'CHROME_BIN debe apuntar al ejecutable de Chrome o Chromium.');

            return $configured;
        }

        // npm run browser:install keeps each release in its own directory.
        $binary = PHP_OS_FAMILY === 'Windows' ? 'chrome-headless-shell.exe' : 'chrome-headless-shell';
        $installed = glob(base_path(".browsers/chrome-headless-shell/*/*/$binary")) ?: [];
        rsort($installed, SORT_NATURAL);
        foreach ($installed as $path) {
            if (is_file($path) && is_executable($path)) {
                return $path;
            }
        }

        $finder = new ExecutableFinder;
        foreach (['google-chrome', 'google-chrome-stable', 'chromium', 'chromium-browser', 'chrome-headless-shell'] as $name) {
            if ($path = $finder->find($name)) {
                return $path;
            }
        }

        $this->markTestSkipped('Falta Chrome o Chromium. Ejecuta npm run browser:install o define CHROME_BIN.');
    }

    private function offlineLayout(string $html): string
    {
        // Exercise the rendered shell offline, without Vite or a running Laravel server.
        $theme = asset('js/workspace-theme.js').'?v='.hash_file('crc32b', public_path('js/workspace-theme.js'));
        $this->assertStringContainsString('<script src="'.$theme.'"></script>', strstr($html, '</head>', true));
        $html = str_replace('<script src="'.$theme.'"></script>', '<!-- preferences -->', $html);
        $html = preg_replace('~<link [^>]*>|<script [^>]*></script>~', '', $html);
        $preferences = '<script>localStorage.setItem("wm-sidebar-collapsed", "true");</script>'
            .'<script src="file://'.public_path('js/workspace-theme.js').'"></script>';
        $html = str_replace('<!-- preferences -->', $preferences, $html);
        $styles = '';
        foreach (['fallback', 'workspace', 'inventory', 'navigation', 'operations', 'interface'] as $name) {
            $styles .= '<link rel="stylesheet" href="file://'.public_path("css/{$name}.css").'">';
        }

        return str_replace('</head>', $styles.'</head>', $html);
    }

    public function test_report_print_and_excel_actions_stay_together_in_chrome(): void
    {
        $chrome = $this->chromeBinary();
        $response = $this->withSession(['admin_authenticated' => true, 'inventory_username' => 'admin'])
            ->withUnencryptedCookie('wm_sidebar', 'expanded')
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('href="'.route('reports.excel').'"', false);

        $scripts = '<script>let prints = 0; window.print = () => prints++;</script>'
            .'<script src="file://'.public_path('js/workspace-operations.js').'"></script>';
        $scripts .= <<<'HTML'
        <script>
        document.addEventListener('DOMContentLoaded', () => {
            const body = document.body;
            body.dataset.navigation = 'botones de exportación';
            const print = document.querySelector('.report-actions [data-print]');
            const excel = document.querySelector('.report-actions a');
            const left = print.getBoundingClientRect();
            const right = excel.getBoundingClientRect();
            if (!left.width || !right.width || left.top !== right.top || right.right > innerWidth) return;
            body.dataset.navigation = 'separación de botones';
            if (Math.abs(right.left - left.right - 8) > 0.5) return;
            body.dataset.navigation = 'PDF y comparación mensual';
            const pdf = document.querySelector('[data-pdf]');
            pdf.hidden = false;
            const download = pdf.getBoundingClientRect();
            const compare = document.querySelector('.report-extras a').getBoundingClientRect();
            if (!download.width || !compare.width || compare.right > innerWidth ||
                Math.max(compare.left - download.right, compare.top - download.bottom) < 15.5) return;
            if (innerWidth <= 520 && compare.top < download.bottom) return;
            body.dataset.navigation = 'imprimir informe';
            print.click();
            if (prints !== 1) return;
            body.dataset.navigation = innerWidth > 900 ? 'escritorio' : 'móvil';
        });
        </script>
        HTML;

        $this->assertLayoutInChrome($chrome, $this->offlineLayout($response->getContent()), $scripts);
    }

    public function test_account_does_not_move_content_and_menu_changes_width_in_chrome(): void
    {
        $chrome = $this->chromeBinary();
        $html = $this->offlineLayout($this->workspace());
        $scripts = '<script>let alertRequests = 0; window.fetch = async () => { alertRequests++; return {ok:true, json:async () => ({alerts:[]})}; };</script>';
        // Measure the layout before deferred navigation scripts can correct it.
        $scripts .= <<<'HTML'
        <script>
        const receiptForm = document.createElement('form');
        receiptForm.dataset.receipt = '';
        receiptForm.dataset.confirm = 'Recibir compra';
        receiptForm.innerHTML = '<div class="receipt-tools" hidden><button type="button" data-fill></button><button type="button" data-clear></button></div>'
            + '<input type="number" data-line="Papel (P01)" min="0" max="8" value="0" required>'
            + '<input type="number" data-line="Carpeta (C02)" min="0" max="2" value="0" required>'
            + '<output class="receipt-summary" hidden></output><button type="submit">Recibir</button>';
        document.body.append(receiptForm);
        const catalog = document.querySelector('.inventory-catalog');
        const layoutNodes = Array.from(document.querySelectorAll('main, main *')).filter(node =>
            node === catalog || (node.compareDocumentPosition(catalog) & Node.DOCUMENT_POSITION_FOLLOWING));
        const geometry = node => {
            const rect = node.getBoundingClientRect();
            return [rect.top, rect.height, rect.width, getComputedStyle(node).fontFamily];
        };
        const initialGeometry = layoutNodes.map(geometry);
        const tourTrigger = document.querySelector('[data-start-tour]');
        const initialTourGeometry = geometry(tourTrigger);
        const initialTourDisabled = tourTrigger.disabled;
        const initialActionGeometry = geometry(document.querySelector('.inventory-intro-actions'));
        const initialFont = document.fonts.status + '/' + document.fonts.check('16px Inter');
        const initialMain = document.querySelector('main').getBoundingClientRect().top;
        const initialCatalog = document.querySelector('.inventory-catalog').getBoundingClientRect().top;
        const initialWidth = document.querySelector('.workspace-sidebar').offsetWidth;
        const initialLeft = document.querySelector('main').offsetLeft;
        const initialTop = document.querySelector('.workspace-nav-link').getBoundingClientRect().top;
        </script>
        HTML;
        foreach (['navigation', 'profile', 'operations', 'search'] as $name) {
            $scripts .= '<script src="file://'.public_path("js/workspace-{$name}.js").'"></script>';
        }
        foreach (['product-autocomplete', 'inventory', 'form-feedback'] as $name) {
            $scripts .= '<script src="file://'.public_path("js/{$name}.js").'"></script>';
        }
        $check = <<<'HTML'
        <script>
        document.addEventListener('DOMContentLoaded', () => {
            const progress = step => document.body.dataset.navigation = step;
            progress('posición inicial');
            const get = selector => document.querySelector(selector);
            const top = get('main').getBoundingClientRect().top;
            const catalogTop = get('.inventory-catalog').getBoundingClientRect().top;
            if (top !== initialMain || catalogTop !== initialCatalog) {
                progress('posición inicial: main ' + initialMain + ' -> ' + top
                    + '; catálogo ' + initialCatalog + ' -> ' + catalogTop
                    + '; viewport ' + innerWidth + '; fuentes ' + initialFont + ' -> ' + document.fonts.status
                    + '/' + document.fonts.check('16px Inter')
                    + '; cambios ' + JSON.stringify(layoutNodes.map((node, index) => ({
                        node: node.tagName + '.' + (node.getAttribute('class') || ''),
                        before: initialGeometry[index], after: geometry(node)
                    })).filter(item => item.before[1] !== item.after[1] || item.before[2] !== item.after[2]).slice(0, 20)));
                return;
            }
            progress('guía rápida sin desplazamiento');
            if (!initialTourDisabled || tourTrigger.disabled || !initialTourGeometry[2] ||
                JSON.stringify(geometry(tourTrigger)) !== JSON.stringify(initialTourGeometry) ||
                JSON.stringify(geometry(get('.inventory-intro-actions'))) !== JSON.stringify(initialActionGeometry)) return;
            tourTrigger.focus();
            if (document.activeElement !== tourTrigger) return;
            tourTrigger.click();
            const tour = get('#wm-tour');
            if (!tour.open || !tour.querySelector('[data-tour-counter]').textContent.includes('Paso 1 de')) return;
            tour.querySelector('[data-tour-close]').click();
            if (tour.open || get('.inventory-catalog').getBoundingClientRect().top !== initialCatalog) return;
            progress('notificaciones y perfil');
            const bell = get('.wm-alerts');
            if (alertRequests !== 0 || !get('[data-list-alerts] a.button')?.textContent.includes('Productos por reponer')) return;
            bell.querySelector('summary').click();
            bell.dispatchEvent(new Event('toggle'));
            if (alertRequests !== 1) return;
            const inbox = get('.wm-inbox').getBoundingClientRect();
            if (!inbox.width || inbox.left < 0 || inbox.right > innerWidth || get('main').getBoundingClientRect().top !== top) return;
            progress('buscador global');
            get('.wm-find-button').click();
            const finder = get('#wm-find');
            if (!finder.open || !finder.querySelector('[data-modules] a') || finder.getBoundingClientRect().right > innerWidth) return;
            finder.querySelector('.wm-close').click();
            get('.profile-summary').click();
            if (bell.open) return;
            const panel = get('.workspace-actions').getBoundingClientRect();
            if (!panel.height || panel.right > innerWidth || panel.left < 0 || get('main').getBoundingClientRect().top !== top) return;
            const picker = get('[data-theme-picker]');
            picker.value = 'dark';
            picker.dispatchEvent(new Event('change'));
            if (document.documentElement.dataset.theme !== 'dark') return;
            get('.profile-trigger').click();
            if (!get('#profile-editor').open) return;
            get('#profile-editor').close();
            if (innerWidth > 900) {
                progress('barra lateral');
                const sidebar = get('.workspace-sidebar');
                const width = sidebar.offsetWidth;
                const toggle = get('[data-sidebar-toggle]');
                if (width !== initialWidth || get('main').offsetLeft !== initialLeft) return;
                if (get('.workspace-nav-link').getBoundingClientRect().top !== initialTop) return;
                if (toggle.getAttribute('aria-expanded') !== 'false') return;
                toggle.click();
                if (sidebar.offsetWidth <= width || localStorage.getItem('wm-sidebar-collapsed') !== 'false') return;
                toggle.click();
                if (sidebar.offsetWidth !== width || localStorage.getItem('wm-sidebar-collapsed') !== 'true') return;
            } else {
                progress('menú móvil');
                get('[data-menu-toggle]').click();
                if (!get('.mobile-navigation').open) return;
                get('.mobile-navigation .wm-close').click();
                if (get('.mobile-navigation').open) return;
            }
            if (get('[data-activity]').hidden || get('.wm-alerts').hidden) return;
            progress('recepción parcial');
            const receive = receiptForm.querySelector('[type="submit"]');
            if (!receive.disabled) return;
            receiptForm.querySelector('[data-fill]').click();
            if (receive.disabled || !receiptForm.querySelector('output').textContent.includes('recibir: 10')) return;
            receiptForm.querySelector('[data-clear]').click();
            if (!receive.disabled) return;
            const amount = receiptForm.querySelector('input');
            amount.value = '3';
            amount.dispatchEvent(new Event('input', { bubbles: true }));
            receive.click();
            const review = get('#operation-description').textContent;
            if (!get('#operation-confirm').open || !review.includes('Papel (P01) × 3') || review.includes('C02') || !review.includes('después: 7')) return;
            get('#operation-confirm [data-cancel]').click();
            receiptForm.remove();
            progress('formularios del catálogo');
            const create = get('#nuevo-producto');
            const movement = get('#registrar-movimiento');
            if (!create.hidden || !movement.hidden) return;
            const visit = hash => {
                history.replaceState(null, '', hash);
                window.dispatchEvent(new HashChangeEvent('hashchange'));
            };
            visit('#nuevo-producto');
            if (create.hidden || !movement.hidden || document.activeElement !== create.querySelector('h2')) return;
            visit('#productos');
            if (!create.hidden || !movement.hidden) return;
            visit('#nuevo-producto');
            progress('validación de existencias');
            const quantityInput = get('#product-stock');
            const help = quantityInput.getAttribute('aria-describedby');
            quantityInput.value = '-1';
            quantityInput.dispatchEvent(new Event('input', { bubbles: true }));
            if (quantityInput.getAttribute('aria-invalid') !== 'true' || !get('.wm-validation').textContent.includes('mínimo')) return;
            quantityInput.value = '0';
            quantityInput.dispatchEvent(new Event('input', { bubbles: true }));
            if (quantityInput.hasAttribute('aria-invalid') || quantityInput.getAttribute('aria-describedby') !== help) return;
            if (getComputedStyle(get('.catalog-table thead')).position !== 'sticky') return;
            progress('vista previa de existencias');
            const initialStock = get('#product-stock');
            const stockPreview = get('#initial-stock-preview');
            for (const [value, label] of [['1', 'Stock bajo'], ['6', 'Disponible'], ['0', 'Agotado']]) {
                initialStock.value = value;
                initialStock.dispatchEvent(new Event('input', { bubbles: true }));
                if (stockPreview.hidden || !stockPreview.textContent.includes(label)) return;
            }
            progress('registro de movimiento');
            get('.catalog-toggle button').click();
            get('[data-movement-product]').click();
            if (!get('#movement-product-id').value || movement.hidden || !create.hidden) return;
            if (document.activeElement !== get('#movement-type')) return;
            const change = (field, value) => {
                field.value = value;
                field.dispatchEvent(new Event('change', { bubbles: true }));
            };
            const reason = get('#movement-reason');
            const type = get('#movement-type');
            change(reason, 'loss');
            if (type.value !== 'exit' || !get('#movement-preview').textContent.includes('Saldo previsto: 2')) return;
            progress('saldo previsto y límite de salida');
            const units = get('#movement-quantity');
            if (get('#movement-expected-stock').value !== '3' || !get('#movement-preview').textContent.includes('Stock bajo')) return;
            change(units, '4');
            if (units.validity.valid) return;
            change(units, '3');
            if (!units.validity.valid || !get('#movement-preview').textContent.includes('agotado')) return;
            change(units, '1');
            change(type, 'entry');
            if (reason.validity.valid) return;
            progress('volver a movimiento general');
            change(reason, '');
            if (!reason.validity.valid || type.value !== 'entry') return;
            progress('lote y vencimiento');
            change(reason, 'loss');
            change(get('#movement-expiry'), '2028-01-01');
            if (!get('#movement-lot').validity.valueMissing) return;
            get('#movement-lot').value = 'ABC-1';
            get('#movement-notes').value = 'Revisión interna';
            get('#movement-notes').form.requestSubmit();
            const description = get('#operation-description').textContent;
            if (!get('#operation-confirm').open || !description.includes('Papel tamaño carta') ||
                !description.includes('Revisión interna') || !description.includes('Lote ABC-1') || !description.includes('Vence 2028-01-01')) return;
            get('#operation-confirm [data-cancel]').click();
            progress('confirmación y envío único');
            const form = document.createElement('form');
            form.method = 'post';
            form.dataset.confirm = 'Eliminar producto de prueba';
            form.innerHTML = '<button type="submit">Eliminar</button>';
            get('main').append(form);
            let submissions = 0;
            document.addEventListener('submit', event => {
                if (!event.defaultPrevented) submissions++;
                event.preventDefault();
            });
            form.requestSubmit();
            const dialog = get('#operation-confirm');
            if (!dialog.open || submissions || dialog.getBoundingClientRect().width > innerWidth) return;
            dialog.querySelector('[data-cancel]').click();
            if (dialog.open || submissions) return;
            form.requestSubmit();
            dialog.querySelector('[data-accept]').click();
            form.requestSubmit();
            if (submissions !== 1 || dialog.open || !form.hasAttribute('aria-busy')) return;
            if (!get('[data-progress-message]').textContent) return;
            window.dispatchEvent(new Event('pageshow'));
            if (form.hasAttribute('aria-busy') || get('[data-progress-message]').textContent) return;
            progress(innerWidth > 900 ? 'escritorio' : 'móvil');
        });
        </script>
        HTML;
        $this->assertLayoutInChrome($chrome, $html, $scripts.$check, [1280 => 'escritorio', 500 => 'móvil', 390 => 'móvil']);
    }

    public function test_employee_directory_fits_mobile_and_supports_keyboard_error_navigation(): void
    {
        $chrome = $this->chromeBinary();
        User::create([
            'name' => str_repeat('W', 120),
            'username' => 'employee.mobile',
            'password' => 'employee-secret',
            'role' => 'employee',
            'is_active' => true,
        ]);

        $this->withSession(['admin_authenticated' => true])
            ->from(route('users.index'))
            ->post(route('users.store'), [
                'name' => 'Prueba',
                'username' => 'employee.mobile',
                'password' => 'employee-secret',
                'password_confirmation' => 'employee-secret',
            ])->assertSessionHasErrors('username');
        $html = $this->offlineLayout($this->get(route('users.index'))->assertOk()->getContent());
        $scripts = '<script>window.fetch = async () => ({ok: true, json: async () => ({alerts: []})});</script>'
            .'<script src="file://'.public_path('js/workspace-operations.js').'"></script>'
            .'<script src="file://'.public_path('js/form-feedback.js').'"></script>';
        $scripts .= <<<'HTML'
        <script>
        const reviewErrors = document.querySelector('.wm-toast[data-level=error] .wm-review-errors');
        reviewErrors.click();
        if (!document.activeElement.matches('[data-error-summary]')) throw new Error('El resumen no recibió el foco');
        const directory = document.querySelector('.employee-directory');
        const link = document.querySelector('[data-error-summary] a.button');
        if (link && directory.scrollWidth <= directory.clientWidth + 1) {
            link.click();
            if (document.activeElement.id === 'new-user-username') {
                document.body.dataset.navigation = innerWidth > 900 ? 'escritorio' : 'móvil';
            }
        }
        </script>
        HTML;
        $this->assertLayoutInChrome($chrome, $html, $scripts);
    }

    public function test_replenishment_and_monthly_reports_fit_mobile_and_desktop(): void
    {
        $chrome = $this->chromeBinary();
        $this->workspace();
        Product::query()->update(['name' => str_repeat('W', 145)]);
        $scripts = <<<'HTML'
        <script>
        document.addEventListener('DOMContentLoaded', () => {
            const panel = document.querySelector('.wm-insights');
            document.body.dataset.navigation = 'ancho del panel';
            if (panel.scrollWidth > panel.clientWidth + 1 || panel.getBoundingClientRect().right > innerWidth + 1) return;
            document.body.dataset.navigation = innerWidth > 900 ? 'escritorio' : 'móvil';
        });
        </script>
        HTML;
        foreach (['workspace.notifications', 'reports.monthly'] as $route) {
            $html = $this->get(route($route))->assertOk()->getContent();
            $this->assertLayoutInChrome($chrome, $this->offlineLayout($html), $scripts);
        }
    }

    public function test_module_pages_keep_horizontal_scrolling_inside_tables(): void
    {
        $chrome = $this->chromeBinary();
        $shell = $this->workspace();
        $product = Product::firstOrFail();
        $this->post(route('reservations.store'), [
            'token' => 'e5744e6f-572a-42ca-b28e-fb47d5cf2946', 'destination' => 'Mantenimiento',
            'quantity' => 2, 'needed_on' => today()->toDateString(), 'product_id' => $product->id,
        ])->assertSessionHasNoErrors();
        $this->post(route('reservations.decide', 1), ['decision' => 'reserve', 'revision' => 1])->assertSessionHasNoErrors();
        $pages = ['reservations.form' => $this->get(route('reservations.index', ['product' => $product->id]))->assertOk()->getContent()];
        foreach ([
            'dashboard', 'products.review', 'workspace.notifications', 'movements.index', 'stock-count.index',
            'reports.index', 'reports.monthly', 'categories.index', 'suppliers.index',
            'purchases.index', 'purchases.create', 'purchases.plan', 'purchases.performance',
            'operations', 'reservations.index', 'inventory.abc', 'supplier-deliveries.index',
            'product-audits.index', 'users.index', 'users.activity', 'settings.edit', 'settings.diagnostics', 'backups.index',
        ] as $route) {
            $pages[$route] = $this->get(route($route))->assertOk()->getContent();
        }
        foreach (['history', 'losses', 'purchases'] as $tab) {
            $pages['operations.'.$tab] = $this->get(route('operations', ['tab' => $tab]))->assertOk()->getContent();
        }
        $this->post(route('logout'));
        User::create([
            'name' => 'Marta', 'username' => 'portal.test', 'password' => 'supplier-test',
            'role' => 'supplier', 'is_active' => true,
            'supplier_id' => Supplier::create(['name' => 'Empaque'])->id,
        ]);
        $this->post(route('login.store'), ['username' => 'portal.test', 'password' => 'supplier-test'])
            ->assertSessionHas('inventory_role', 'supplier');
        $pages['supplier.dashboard'] = $this->get(route('supplier.dashboard'))->assertOk()->getContent();

        if (getenv('WM_CAPTURE_UI') === '1') {
            foreach ($pages as $route => $html) {
                $this->capturePage($chrome, $route, $html);
            }
        }

        // Measure each rendered page in the same Chrome process at each width.
        $scripts = '<script>const pages = '.json_encode($pages, JSON_HEX_TAG | JSON_THROW_ON_ERROR).';</script>';
        $scripts .= <<<'HTML'
        <script>
        document.addEventListener('DOMContentLoaded', () => {
            const issues = [];
            for (const [route, html] of Object.entries(pages)) {
                const page = new DOMParser().parseFromString(html, 'text/html');
                const main = page.querySelector('main');
                document.querySelector('main').replaceWith(main);
                if (route === 'dashboard') {
                    const density = main.querySelector('.catalog-density');
                    density.hidden = false;
                    const filters = main.querySelector('.catalog-filters').getBoundingClientRect();
                    const toggle = density.getBoundingClientRect();
                    if (main.querySelector('#product-search').clientWidth < 120 ||
                        (filters.top < toggle.bottom && filters.right > toggle.left)) {
                        issues.push('buscador o filtros del catálogo');
                    }
                }
                for (const link of main.querySelectorAll('a[href]')) {
                    const style = getComputedStyle(link);
                    if (style.textDecorationLine.includes('underline') || parseFloat(style.borderTopWidth) === 0) {
                        issues.push(route + ' ' + link.textContent.trim());
                    }
                }
                if (main.scrollWidth > main.clientWidth + 1 || main.getBoundingClientRect().right > innerWidth + 1) {
                    const bad = [...main.querySelectorAll('*')].find(el =>
                        !el.closest('.table-scroll') && el.getBoundingClientRect().right > innerWidth + 1);
                    issues.push(route + ' ' + (bad?.className || bad?.tagName || main.scrollWidth));
                }
            }
            document.body.dataset.navigation = issues.join(', ') || (innerWidth > 900 ? 'escritorio' : 'móvil');
        });
        </script>
        HTML;
        $this->assertLayoutInChrome($chrome, $this->offlineLayout($shell), $scripts, [390 => 'móvil', 768 => 'móvil', 1280 => 'escritorio']);
    }

    private function capturePage(string $chrome, string $route, string $html): void
    {
        $path = storage_path('framework/ui-review');
        if (! is_dir($path)) {
            mkdir($path, 0700, true);
        }
        $file = $path.'/'.$route.'.html';
        $script = '<script>document.documentElement.dataset.theme="dark";</script>';
        file_put_contents($file, str_replace('</body>', $script.'</body>', $this->offlineLayout($html)));
        try {
            (new Process([
                $chrome, '--headless', '--disable-gpu', '--no-first-run', '--disable-background-networking',
                '--window-size=1280,1050', '--hide-scrollbars', '--screenshot='.$path.'/'.$route.'.png', 'file://'.$file,
            ]))->mustRun();
        } finally {
            @unlink($file);
        }
    }

    public function test_blue_branding_is_preserved_across_theme_preferences_in_chrome(): void
    {
        $chrome = $this->chromeBinary();
        $scripts = <<<'HTML'
        <script>
        document.addEventListener('DOMContentLoaded', () => {
            const root = document.documentElement;
            const picker = document.querySelector('[data-theme-picker]');
            const progress = step => document.body.dataset.navigation = step;
            const token = name => getComputedStyle(root).getPropertyValue(name).trim().toLowerCase();
            const palettes = {
                light: ['#2563eb', '#1d56bd', '#82caff'],
                dark: ['#94bdff', '#a8ceff', '#82caff']
            };
            for (const preference of ['light', 'dark', 'system']) {
                progress('tema ' + preference);
                picker.value = preference;
                picker.dispatchEvent(new Event('change'));
                const expected = preference === 'system'
                    ? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
                    : preference;
                if (root.dataset.theme !== expected) return;
                if (localStorage.getItem('inventariowm-theme') !== preference) return;
                progress('paleta ' + preference);
                const actual = ['--wm-primary', '--ui-accent', '--wm-mark'].map(token);
                if (actual.some((value, index) => value !== palettes[expected][index])) return;
                progress('estados ' + preference);
                const states = ['--ui-success-mark', '--ui-warning-mark', '--ui-danger-mark'].map(token);
                if (states.some(value => !value) || new Set(states).size !== 3 || states.includes(actual[0])) return;
            }
            progress(innerWidth > 900 ? 'escritorio' : 'móvil');
        });
        </script>
        HTML;

        $this->assertLayoutInChrome($chrome, $this->offlineLayout($this->workspace()), $scripts);
    }

    private function assertLayoutInChrome(string $chrome, string $html, string $scripts, array $widths = [1280 => 'escritorio', 390 => 'móvil']): void
    {
        $file = sys_get_temp_dir().'/wm-'.bin2hex(random_bytes(12)).'.html';
        try {
            file_put_contents($file, str_replace('</body>', $scripts.'</body>', $html));
            $command = [$chrome, '--headless', '--disable-gpu', '--no-first-run', '--disable-background-networking'];
            if (getenv('WM_CHROME_NO_SANDBOX') === '1') {
                $command[] = '--no-sandbox';
            }
            foreach ($widths as $width => $layout) {
                $process = new Process([...$command, "--window-size={$width},800", '--dump-dom', 'file://'.$file]);
                try {
                    $process->mustRun();
                } catch (ProcessFailedException|ProcessSignaledException $exception) {
                    $error = $process->getErrorOutput();
                    if (preg_match('/error while loading shared libraries: ([^:]+):/', $error, $missing)) {
                        $this->fail("Chrome necesita {$missing[1]}. En Codespaces con Chrome local, ejecuta npm run browser:deps y repite la prueba.");
                    }
                    if (str_contains($error, 'No usable sandbox') || str_contains($error, 'Running as root without --no-sandbox')) {
                        $this->fail('Chrome no pudo iniciar su sandbox. Revisa las opciones para contenedores en docs/PRUEBAS_Y_CALIDAD.md.');
                    }

                    throw $exception;
                }
                preg_match('/<body\b[^>]* data-navigation="([^"]+)"/', $process->getOutput(), $result);
                $this->assertSame($layout, $result[1] ?? 'sin iniciar', "Prueba de navegación a {$width} px. Última etapa ejecutada");
            }
        } finally {
            @unlink($file);
        }
    }
}
