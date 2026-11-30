<?php

namespace App\Pages;

use App\Enums\HR\ExpenseStatus;
use App\Models\Blog\Author;
use App\Models\Blog\Post;
use App\Models\Blog\PostCategory;
use App\Models\HR\Department;
use App\Models\HR\Employee;
use App\Models\HR\Expense;
use App\Models\HR\LeaveRequest;
use App\Models\HR\Project;
use App\Models\HR\Task;
use App\Models\Shop\Brand;
use App\Models\Shop\Customer;
use App\Models\Shop\Order;
use App\Models\Shop\Product;
use Composer\InstalledVersions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Concerns\InteractsWithHeader;
use Oriel\Oriel\Resources\PolicyCheck;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\Custom;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Icon;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Text;

/**
 * The demo's welcome dashboard (`app/Filament/Pages/Dashboard.php`): the account widget, the
 * framework's information widget and the features overview (`app/Filament/Widgets/FeaturesOverview.php`),
 * whose 61 features in 7 categories each link to the page or record here that shows it.
 */
class WelcomePage extends Page
{
    use InteractsWithHeader;

    protected static ?string $title = 'Welcome';

    protected static ?string $navigationIcon = 'house';

    // Below the demo's -2, which the Team Dashboard already holds, so the welcome page stays first.
    protected static ?int $navigationSort = -3;

    public function getHeading(): string
    {
        return 'Welcome to the Oriel Playground!';
    }

    /** @return array<Component> */
    protected function content(): array
    {
        $categories = self::categories();
        $features = array_sum(array_map(fn (array $category): int => count($category['features']), $categories));

        return $this->withHeader([
            Grid::make(['md' => 2])->schema([self::account(), self::information()]),
            Section::make('Features Overview')
                ->key('features-overview')
                ->description('Click any feature to see it in action across the playground')
                ->icon('sparkles')
                ->headerActions([Badge::make(Str::plural('feature', $features, prependCount: true))])
                // The demo's own view, not a Filament component: its cards flow in CSS columns and a feature's whole row is its link.
                ->schema([Custom::make('playground:feature-categories')->key('feature-categories')->prop('categories', $categories)]),
        ]);
    }

    /**
     * The demo's account widget (v5's `widgets/account-widget.blade.php`): the reader's initials avatar, "Welcome", the name
     * and Sign out; as signing in is optional here, a guest gets the shell's guest and Sign in. Core has no account widget or
     * avatar node, so the avatar is the application's own component.
     */
    private static function account(): Section
    {
        $user = auth()->user();

        return Section::make()->key('account')->schema([
            Flex::make([
                $user === null
                    ? Icon::make('circle-user')->size('2xl')->color('gray')->grow(false)
                    : Stack::make()->schema([Custom::make('playground:avatar')->key('avatar')->prop('name', $user->name)])->grow(false),
                Stack::make()->gap(1)->schema([
                    Heading::make('Welcome')->level(2),
                    Text::make($user === null ? 'Guest' : $user->name)->color('gray')->size('sm'),
                ]),
                Stack::make()->schema([
                    $user === null
                    ? Action::make('Sign in')->key('sign-in')->url(route('login', absolute: false))->icon('log-in')->color('gray')
                    : Action::make('Sign out')->key('sign-out')->action(route('logout', absolute: false))->icon('log-out')->color('gray'),
                ])->grow(false),
            ])->verticalAlignment('center'),
        ]);
    }

    /** The demo's FilamentInfoWidget for this framework: its name, the installed core's version, its documentation and its source. */
    private static function information(): Section
    {
        $source = 'https://github.com/orielphp/oriel';

        return Section::make()->key('information')->schema([
            Flex::make([
                Stack::make()->gap(1)->schema([
                    Heading::make('Oriel')->level(2),
                    Text::make(InstalledVersions::getPrettyVersion('oriel/oriel') ?? 'unknown')->color('gray')->size('sm'),
                ]),
                Stack::make()->gap(1)->schema([
                    Action::make('Documentation')->key('documentation')->url("{$source}/blob/main/docs/README.md")->openUrlInNewTab()->icon('book-open')->color('gray')->link(),
                    Action::make('GitHub')->key('github')->url($source)->openUrlInNewTab()->icon('github')->color('gray')->link(),
                ])->grow(false),
            ])->verticalAlignment('center'),
        ]);
    }

    /**
     * The demo's seven categories in its order, each feature linking to the page or record here that shows it, as the demo
     * does (`FeaturesOverview::getCategories()`): a feature whose record is not seeded is dropped, and so is one whose list
     * the reader's policy refuses, so the page shows nothing the pages it links to would not.
     *
     * @return list<array{name: string, icon: string, color: string, features: list<array{name: string, description: string, url: string, resource: string}>}>
     */
    public static function categories(): array
    {
        $order = Order::query()->orderBy('id')->value('id');
        $product = Product::query()->orderBy('id')->value('id');
        $project = Project::query()->orderBy('id')->value('id');
        $employee = Employee::query()->orderBy('id')->value('id');
        $expense = Expense::query()->orderBy('id')->value('id');
        $submittedExpense = Expense::query()->where('status', ExpenseStatus::Submitted)->orderBy('id')->value('id');
        $post = Post::query()->orderBy('id')->value('id');
        $draftPost = Post::query()->whereNull('published_at')->orderBy('id')->value('id');

        $categories = [
            ['Tables & Columns', 'table', 'blue', [
                self::feature('Searchable & sortable', 'Search the list and sort it from the column headers', Product::class, route('products.index'), 'Products'),
                self::feature('Responsive mobile tables', 'Narrow the window: each row stacks into a readable record card on a phone', Customer::class, route('customers.index'), 'Customers'),
                // shortcut: the demo's thumbnails come from Spatie Media Library, Oriel has no media library plugin, so the images are paths on the public disk; a media library member unlocks it.
                self::feature('Image columns', 'Product thumbnails from the images each product holds', Product::class, route('products.index'), 'Products'),
                self::feature('USD money formatting', 'Order amounts in USD, with no separate currency field', Order::class, route('orders.index'), 'Orders'),
                self::feature('Column summarizers', 'Scroll to the table footer to see the summed order totals and shipping costs', Order::class, route('orders.index'), 'Orders'),
                self::feature('Inline editing', 'Change a status cell inline', LeaveRequest::class, route('leave-requests.index'), 'Leave Requests'),
                self::feature('Table grouping', 'Group the rows from the group control in the table header', Order::class, route('orders.index'), 'Orders'),
                self::feature('Toggleable columns', 'Show and hide columns from the column toggle in the table header', Employee::class, route('employees.index'), 'Employees'),
                self::feature('Color columns', 'Hidden by default: turn on "Team color" from the column toggle to see the swatches', Employee::class, route('employees.index'), 'Employees'),
                self::feature('Column layouts', 'Rows laid out in a split with stacked lines', Author::class, route('blog-authors.index'), 'Authors'),
                self::feature('Drag-and-drop reordering', 'Turn on reordering from the table header, then drag the rows', Brand::class, route('brands.index'), 'Brands'),
                self::feature('Truncated text tooltips', 'Hover over a shortened task title to read the whole of it', Task::class, route('hr-tasks.index'), 'Tasks'),
                self::feature('Copyable columns', 'Click an order number to copy it', Order::class, route('orders.index'), 'Orders'),
            ]],
            ['Forms', 'square-pen', 'emerald', [
                self::feature('Wizard', 'The create form is a wizard, its steps across the top', Order::class, route('orders.create'), 'Orders'),
                self::feature('Repeater', 'See the order items with the order\'s existing lines', Order::class, $order === null ? null : route('orders.edit', ['record' => $order]), 'Orders'),
                self::feature('Builder blocks', 'See the "Plan" tab with its milestone, task group and checkpoint blocks', Project::class, $project === null ? null : route('hr-projects.edit', ['record' => $project]), 'Projects'),
                self::feature('Rich editor', 'Edit the post\'s content in a rich text editor', Post::class, $post === null ? null : route('blog-posts.edit', ['record' => $post]), 'Posts'),
                // shortcut: the demo's upload keeps the images in a Spatie Media Library collection, Oriel has no media library plugin, so the product holds the paths on the public disk; a media library member unlocks it.
                self::feature('Media uploads', 'Several images, reordered by dragging', Product::class, $product === null ? null : route('products.edit', ['record' => $product]), 'Products'),
                self::feature('Color picker', 'Open the create or edit modal to see the color field', Department::class, route('departments.index'), 'Departments'),
                self::feature('Inline create', 'Create a customer from the "+" beside the Customer select', Order::class, route('orders.create'), 'Orders'),
                self::feature('Conditional fields', 'Change "Employment type" to swap Salary for Hourly rate', Employee::class, $employee === null ? null : route('employees.edit', ['record' => $employee]), 'Employees'),
                // shortcut: the demo's SpatieTagsInput keeps the tags in their own tables, Oriel has no Spatie tags plugin, so the post holds them as a list; a tags relationship member unlocks it.
                self::feature('Tags input', 'See the post\'s existing tags in its form', Post::class, $post === null ? null : route('blog-posts.edit', ['record' => $post]), 'Posts'),
                self::feature('Reactive fields', 'Edit the line items and watch the total follow as you type', Expense::class, $expense === null ? null : route('expenses.edit', ['record' => $expense]), 'Expenses'),
                self::feature('Form tabs', 'See the Personal, Employment and Documents & Metadata tabs with the employee\'s data', Employee::class, $employee === null ? null : route('employees.edit', ['record' => $employee]), 'Employees'),
            ]],
            ['Filters', 'funnel', 'violet', [
                self::feature('Query builder', 'Open the filters above the table to build a query of rules', Product::class, route('products.index'), 'Products'),
                self::feature('Select filters', 'Open the filters to pick an employment type, a department and more', Employee::class, route('employees.index'), 'Employees'),
                self::feature('Ternary filter', 'Open the filters to find the three state "Is active" filter', Employee::class, route('employees.index'), 'Employees'),
                self::feature('Trashed filter', 'Open the filters to show or hide deleted orders', Order::class, route('orders.index'), 'Orders'),
                self::feature('Filters above content', 'Click the collapsed filter bar above the table to open it', Product::class, route('products.index'), 'Products'),
            ]],
            ['Table Actions', 'zap', 'amber', [
                self::feature('Action groups', 'Open the "..." menu on any row', Product::class, route('products.index'), 'Products'),
                self::feature('Slide-over modals', 'Click "Ship" on a processing order to open a full height panel', Order::class, route('orders.index'), 'Orders'),
                self::feature('Modal forms', 'Click "Send email" on any row to open a form in a modal', Customer::class, route('customers.index'), 'Customers'),
                self::feature('Modal icon & color', 'Open "..." then "Adjust price" on any row to see the modal\'s own icon and color', Product::class, route('products.index'), 'Products'),
                self::feature('Custom confirmation', 'Click "Put on hold" on an active project\'s row', Project::class, route('hr-projects.index'), 'Projects'),
                self::feature('URL actions', 'Click "Visit website" on a row to open the brand\'s site in a new tab', Brand::class, route('brands.index'), 'Brands'),
                self::feature('Tooltips', 'Hover over a row\'s action icons to read their tooltips', Brand::class, route('brands.index'), 'Brands'),
                self::feature('Dynamic state', 'Open "..." on any row: the toggle shows its own icon, label and color for each employee', Employee::class, route('employees.index'), 'Employees'),
                self::feature('Lifecycle hooks', 'Click "Submit" on a draft expense\'s row: a total of zero is refused before it runs', Expense::class, route('expenses.index'), 'Expenses'),
                self::feature('Infolist modals', 'Click "View profile" in the row menu for a read only slide-over', Employee::class, route('employees.index'), 'Employees'),
                self::feature('Bulk actions', 'Select rows with their checkboxes, then open the bulk actions menu', Product::class, route('products.index'), 'Products'),
                self::feature('Conditional logic', 'Open "..." on orders of different statuses: each status has its own actions', Order::class, route('orders.index'), 'Orders'),
                self::feature('Extra modal footer actions', 'Click "Ship" and find "Ship & notify" in the modal\'s footer', Order::class, route('orders.index'), 'Orders'),
            ]],
            ['Infolists', 'eye', 'cyan', [
                self::feature('Rich text entries', 'Formatted text, badges and the content in prose', Post::class, $post === null ? null : route('blog-posts.view', ['record' => $post]), 'Posts'),
                // shortcut: the demo draws the image from Spatie Media Library, Oriel has no media library plugin, so the entry reads a path on the public disk; a media library member unlocks it.
                self::feature('Media entries', 'The post\'s cover image beside its details', Post::class, $post === null ? null : route('blog-posts.view', ['record' => $post]), 'Posts'),
                self::feature('Repeatable entries', 'The expense\'s lines as a table', Expense::class, $expense === null ? null : route('expenses.view', ['record' => $expense]), 'Expenses'),
            ]],
            ['Page & Header Actions', 'layers', 'rose', [
                self::feature('Replicate action', 'Click "Replicate" in the edit page\'s header', Order::class, $order === null ? null : route('orders.edit', ['record' => $order]), 'Orders'),
                self::feature('Keyboard shortcuts', 'Press Cmd+Shift+P (Ctrl+Shift+P) on this draft\'s view page to publish it', Post::class, $draftPost === null ? null : route('blog-posts.view', ['record' => $draftPost]), 'Posts'),
                self::feature('Export action', 'Click "Export" in the page header', Author::class, route('blog-authors.index'), 'Authors'),
                self::feature('Import action', 'Click "Import" in the page header', PostCategory::class, route('blog-categories.index'), 'Blog Categories'),
                self::feature('Badge on action', 'See the count on "Leave requests" in the page header', Employee::class, route('employees.index'), 'Employees'),
                self::feature('Status workflow', 'A submitted expense\'s view page offers Approve and Reject, as each status offers its own', Expense::class, $submittedExpense === null ? null : route('expenses.view', ['record' => $submittedExpense]), 'Expenses'),
            ]],
            ['Navigation & Pages', 'layout-grid', 'gray', [
                self::feature('Navigation badges', 'The count of new orders on the sidebar item', Order::class, route('orders.index'), 'Orders'),
                self::feature('Sub-navigation', 'Move between the post\'s View, Edit and Comments tabs above the page', Post::class, $post === null ? null : route('blog-posts.view', ['record' => $post]), 'Posts'),
                self::feature('Page tabs', 'Narrow the table with the tabs above it', Employee::class, route('employees.index'), 'Employees'),
                self::feature('Deferred tab badges', 'The status counts load after the page, so the tabs inform without holding up the table', Order::class, route('orders.index'), 'Orders'),
                self::feature('Dashboard widgets', 'The stats, charts and flagged orders table on this page', Order::class, route('shop.dashboard'), 'Shop'),
                self::feature('Manage records', 'Create, edit and delete authors without leaving the list', Author::class, route('blog-authors.index'), 'Authors'),
                self::feature('Relation managers', 'Scroll below the form to the Comments manager', Product::class, $product === null ? null : route('products.edit', ['record' => $product]), 'Products'),
                self::feature('Soft deletes', 'Restore and Force delete in a deleted order\'s edit header, and the trashed filter', Order::class, route('orders.index'), 'Orders'),
                self::feature('Global search', 'Focus the sidebar search with Cmd+K or Ctrl+K', Product::class, route('products.index'), 'Try it!'),
                self::feature('Manage related records', 'The post\'s comments, managed on a page of their own', Post::class, $post === null ? null : route('blog-posts.comments', ['record' => $post]), 'Posts'),
            ]],
        ];

        return array_values(array_filter(array_map(fn (array $category): array => [
            'name' => $category[0],
            'icon' => $category[1],
            'color' => $category[2],
            'features' => array_values(array_map(
                fn (array $feature): array => ['name' => $feature['name'], 'description' => $feature['description'], 'url' => (string) $feature['url'], 'resource' => $feature['resource']],
                array_filter($category[3], fn (array $feature): bool => $feature['url'] !== null && PolicyCheck::allows('viewAny', $feature['model'])),
            )),
        ], $categories), fn (array $category): bool => $category['features'] !== []));
    }

    /**
     * @param  class-string<Model>  $model  the model whose list the reader must be allowed to open
     * @return array{name: string, description: string, model: class-string<Model>, url: ?string, resource: string}
     */
    private static function feature(string $name, string $description, string $model, ?string $url, string $resource): array
    {
        return ['name' => $name, 'description' => $description, 'model' => $model, 'url' => $url, 'resource' => $resource];
    }
}
