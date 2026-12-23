import {
    Activity,
    ArrowRight,
    Award,
    BadgeCheck,
    Bell,
    BookOpen,
    Briefcase,
    Building2,
    Calendar,
    Camera,
    Car,
    ChartColumn,
    Check,
    CircleHelp,
    Clock,
    Cloud,
    Code,
    Coffee,
    Compass,
    CreditCard,
    Download,
    Euro,
    FileText,
    Flag,
    Gift,
    Globe,
    GraduationCap,
    Hammer,
    Handshake,
    Headphones,
    Heart,
    House,
    Info,
    Key,
    Laptop,
    Leaf,
    Lightbulb,
    Lock,
    Mail,
    MapPin,
    MessageCircle,
    Music,
    Package,
    Paintbrush,
    Phone,
    Plane,
    Recycle,
    Rocket,
    Scissors,
    Search,
    Settings,
    ShieldCheck,
    ShoppingBag,
    Smartphone,
    Sparkles,
    Star,
    Store,
    Sun,
    Target,
    ThumbsUp,
    Ticket,
    Timer,
    Trophy,
    Truck,
    Umbrella,
    Users,
    Utensils,
    Wallet,
    Wifi,
    Wrench,
    Zap,
} from 'lucide-react';
import { own } from '@/lib/own';

const icons = {
    activity: Activity,
    'arrow-right': ArrowRight,
    award: Award,
    'badge-check': BadgeCheck,
    bell: Bell,
    'book-open': BookOpen,
    briefcase: Briefcase,
    'building-2': Building2,
    calendar: Calendar,
    camera: Camera,
    car: Car,
    'chart-column': ChartColumn,
    check: Check,
    'circle-help': CircleHelp,
    clock: Clock,
    cloud: Cloud,
    code: Code,
    coffee: Coffee,
    compass: Compass,
    'credit-card': CreditCard,
    download: Download,
    euro: Euro,
    'file-text': FileText,
    flag: Flag,
    gift: Gift,
    globe: Globe,
    'graduation-cap': GraduationCap,
    hammer: Hammer,
    handshake: Handshake,
    headphones: Headphones,
    heart: Heart,
    house: House,
    info: Info,
    key: Key,
    laptop: Laptop,
    leaf: Leaf,
    lightbulb: Lightbulb,
    lock: Lock,
    mail: Mail,
    'map-pin': MapPin,
    'message-circle': MessageCircle,
    music: Music,
    package: Package,
    paintbrush: Paintbrush,
    phone: Phone,
    plane: Plane,
    recycle: Recycle,
    rocket: Rocket,
    scissors: Scissors,
    search: Search,
    settings: Settings,
    'shield-check': ShieldCheck,
    'shopping-bag': ShoppingBag,
    smartphone: Smartphone,
    sparkles: Sparkles,
    star: Star,
    store: Store,
    sun: Sun,
    target: Target,
    'thumbs-up': ThumbsUp,
    ticket: Ticket,
    timer: Timer,
    trophy: Trophy,
    truck: Truck,
    umbrella: Umbrella,
    users: Users,
    utensils: Utensils,
    wallet: Wallet,
    wifi: Wifi,
    wrench: Wrench,
    zap: Zap,
};

const sizes = { sm: 'size-5', md: 'size-7', lg: 'size-10' };

const surfaces = {
    sm: 'p-2 rounded-md',
    md: 'p-3 rounded-lg',
    lg: 'p-4 rounded-lg',
};

const tones = {
    highlight: 'text-highlight',
    default: '',
    // Derived from the inherited colour, so it stays readable on every background.
    muted: 'text-current/80',
};

const fills = {
    highlight: 'bg-primary text-primary-foreground',
    default: 'bg-foreground text-background',
    muted: 'bg-secondary text-secondary-foreground',
};

const aligns = {
    start: 'justify-start',
    center: 'justify-center',
    end: 'justify-end',
};

type Props = {
    name: keyof typeof icons;
    size?: keyof typeof sizes;
    tone?: keyof typeof tones;
    background?: 'none' | 'soft' | 'solid';
    align?: keyof typeof aligns;
    label?: string;
};

export default function Icon({
    name,
    size = 'md',
    tone = 'highlight',
    background = 'none',
    align = 'start',
    label,
}: Props) {
    const Drawing = own(icons, name);

    if (!Drawing) {
        return null;
    }

    return (
        <div className={`flex ${own(aligns, align)}`}>
            <span
                className={`${own(background === 'solid' ? fills : tones, tone)} ${background === 'none' ? '' : own(surfaces, size)} ${background === 'soft' ? 'bg-current/10' : ''}`}
            >
                <Drawing
                    role={label ? 'img' : undefined}
                    aria-label={label}
                    aria-hidden={label ? undefined : true}
                    className={own(sizes, size)}
                />
            </span>
        </div>
    );
}
