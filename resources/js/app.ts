import { createInertiaApp } from '@inertiajs/vue3';
import {
    Anchor,
    Archive,
    BadgeCheck,
    Ban,
    Banknote,
    Bell,
    BellRing,
    BookOpen,
    Bookmark,
    Box,
    Briefcase,
    Building2,
    Cake,
    CalendarDays,
    ChevronDown,
    ChevronUp,
    CircleUser,
    ClipboardCheck,
    ClipboardList,
    Clock,
    Copy,
    Database,
    DollarSign,
    Ellipsis,
    ExternalLink,
    Eye,
    EyeOff,
    FileText,
    Flag,
    Flame,
    Folder,
    FolderKanban,
    Gift,
    Globe,
    GraduationCap,
    Group,
    Heading,
    Heart,
    Hourglass,
    House,
    IdCard,
    Image as ImageIcon,
    Images,
    Inbox,
    Layers,
    LayoutDashboard,
    LayoutGrid,
    List,
    ListChecks,
    ListOrdered,
    Loader,
    Lock,
    LogIn,
    LogOut,
    MessageSquare,
    MessageSquareText,
    Minus,
    Monitor,
    MousePointerClick,
    Newspaper,
    Package,
    PanelsTopLeft,
    Pause,
    Pin,
    Pencil,
    Pilcrow,
    Play,
    Power,
    Puzzle,
    Quote,
    Receipt,
    RefreshCw,
    Repeat,
    Rocket,
    RotateCcw,
    Send,
    Settings,
    Shield,
    ShoppingBag,
    ShoppingCart,
    Sparkles,
    Star,
    StarOff,
    SquarePen,
    Sun,
    Table,
    TableProperties,
    Tag,
    Text,
    TextCursorInput,
    Timer,
    Trash2,
    Truck,
    User,
    UserPlus,
    Users,
    UsersRound,
    WandSparkles,
    Wrench,
    X,
    Zap,
} from '@lucide/vue';
import { createOriel, registerIcons } from '@orielphp/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import OrielDemoLayout from '@/layouts/OrielDemoLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { GitHubMark, TwitterMark } from '@/lib/brandIcons';
import { initializeFlashToast } from '@/lib/flashToast';
// vue-sonner's stylesheet comes from @orielphp/vue3/oriel.css, which app.css loads on every page.

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

// The host-extension path for icons: the Builder demo's blocks, the project view's owner entry and
// the navigation statics on the pages and resources name their own icons, and the core registry is
// a small curated set, so the names are registered here.
registerIcons({
    anchor: Anchor,
    heading: Heading,
    text: Text,
    quote: Quote,
    user: User,
    bell: Bell,
    'bell-ring': BellRing,
    'circle-user': CircleUser,
    database: Database,
    'folder-kanban': FolderKanban,
    group: Group,
    hourglass: Hourglass,
    images: Images,
    'layout-dashboard': LayoutDashboard,
    'list-checks': ListChecks,
    'list-ordered': ListOrdered,
    loader: Loader,
    'mouse-pointer-click': MousePointerClick,
    'panels-top-left': PanelsTopLeft,
    pilcrow: Pilcrow,
    settings: Settings,
    'table-properties': TableProperties,
    tag: Tag,
    'text-cursor-input': TextCursorInput,
    timer: Timer,
    users: Users,
    'users-round': UsersRound,
    'wand-sparkles': WandSparkles,
    zap: Zap,
    archive: Archive,
    image: ImageIcon,
    lock: Lock,
    pin: Pin,
    star: Star,
    'star-off': StarOff,
    shield: Shield,
    bookmark: Bookmark,
    box: Box,
    'dollar-sign': DollarSign,
    'external-link': ExternalLink,
    eye: Eye,
    'eye-off': EyeOff,
    'message-square': MessageSquare,
    'message-square-text': MessageSquareText,
    newspaper: Newspaper,
    package: Package,
    puzzle: Puzzle,
    pencil: Pencil,
    truck: Truck,
    'badge-check': BadgeCheck,
    'refresh-cw': RefreshCw,
    'rotate-ccw': RotateCcw,
    'shopping-bag': ShoppingBag,
    'shopping-cart': ShoppingCart,
    sparkles: Sparkles,
    // HR: navigation, row actions, modal icons and the HR enums' badge glyphs.
    banknote: Banknote,
    briefcase: Briefcase,
    'building-2': Building2,
    clock: Clock,
    copy: Copy,
    'file-text': FileText,
    gift: Gift,
    'graduation-cap': GraduationCap,
    heart: Heart,
    'id-card': IdCard,
    power: Power,
    sun: Sun,
    'trash-2': Trash2,
    x: X,
    // HR leave requests and expenses: navigation, wizard steps, row actions and the expense enums' glyphs.
    cake: Cake,
    'calendar-days': CalendarDays,
    ellipsis: Ellipsis,
    flag: Flag,
    globe: Globe,
    list: List,
    monitor: Monitor,
    receipt: Receipt,
    send: Send,
    wrench: Wrench,
    // Projects: navigation, row actions and the project and task enums' glyphs.
    ban: Ban,
    'chevron-down': ChevronDown,
    'chevron-up': ChevronUp,
    'clipboard-check': ClipboardCheck,
    'clipboard-list': ClipboardList,
    flame: Flame,
    folder: Folder,
    inbox: Inbox,
    minus: Minus,
    pause: Pause,
    play: Play,
    repeat: Repeat,
    'square-pen': SquarePen,
    'user-plus': UserPlus,
    // Blog: navigation, the publish actions and the authors' handles (the brand marks, also the welcome page's GitHub link).
    github: GitHubMark,
    twitter: TwitterMark,
    layers: Layers,
    rocket: Rocket,
    // The HR dashboard's turnover stat.
    'log-out': LogOut,
    // The welcome page: its navigation item, the account card's Log in, the framework card's documentation link and the feature categories.
    house: House,
    'book-open': BookOpen,
    'log-in': LogIn,
    table: Table,
    'layout-grid': LayoutGrid,
});

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'OrielPage':
                return OrielDemoLayout;
            case name === 'OrielSimplePage':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    progress: {
        color: '#4B5563',
    },
    // Overlays stay on the body, the path every other application takes. `?overlays=wrapper` opts a
    // page into the themed wrapper in app.blade.php, so the teleport browser test can reach it.
    withApp(app) {
        const wrapper =
            new URLSearchParams(window.location.search).get('overlays') ===
            'wrapper';

        app.use(createOriel(wrapper ? { teleportTo: '#oriel-overlays' } : {}));
    },
});

initializeTheme();

initializeFlashToast();
