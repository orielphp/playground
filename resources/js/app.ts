import { createInertiaApp } from '@inertiajs/vue3';
import {
    BadgeCheck,
    Banknote,
    Bell,
    Bookmark,
    Box,
    Briefcase,
    Building2,
    Cake,
    CalendarDays,
    CircleUser,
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
    FolderKanban,
    Gift,
    Globe,
    GraduationCap,
    Group,
    Heading,
    Heart,
    Hourglass,
    IdCard,
    Images,
    LayoutDashboard,
    List,
    ListChecks,
    ListOrdered,
    Loader,
    MessageSquare,
    Monitor,
    MousePointerClick,
    Package,
    PanelsTopLeft,
    Pencil,
    Pilcrow,
    Power,
    Quote,
    Receipt,
    RefreshCw,
    RotateCcw,
    Send,
    Settings,
    ShoppingBag,
    ShoppingCart,
    Sparkles,
    Sun,
    TableProperties,
    Tag,
    Text,
    TextCursorInput,
    Timer,
    Trash2,
    Truck,
    User,
    Users,
    UsersRound,
    WandSparkles,
    Wrench,
    X,
    Zap,
} from '@lucide/vue';
import { registerIcons } from '@orielphp/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import OrielDemoLayout from '@/layouts/OrielDemoLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';
// vue-sonner's stylesheet comes from @orielphp/vue3/oriel.css; the starter kit's Sonner.vue imports
// it for non-Oriel pages.

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

// The host-extension path for icons: the Builder demo's blocks, the project view's owner entry and
// the navigation statics on the pages and resources name their own icons, and the core registry is
// a small curated set, so the names are registered here.
registerIcons({
    heading: Heading,
    text: Text,
    quote: Quote,
    user: User,
    bell: Bell,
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
    bookmark: Bookmark,
    box: Box,
    'dollar-sign': DollarSign,
    'external-link': ExternalLink,
    eye: Eye,
    'eye-off': EyeOff,
    'message-square': MessageSquare,
    package: Package,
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
});

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'Welcome':
                return null;
            case name === 'OrielPage':
                return OrielDemoLayout;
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
});

initializeTheme();

initializeFlashToast();
