import {
    AppWindow, Archive, BadgeCheck, FlaskConical, Globe, Home, Image, Inbox, KeyRound, Layers, LayoutGrid, Mail, Megaphone, Package, ScrollText, ShieldAlert, ToggleRight, UserCog, Users, Video, Workflow,
    type LucideIcon,
} from 'lucide-react';

/** Peta nama ikon (disimpan di basis data) ke ikon lucide-react. */

const map: Record<string, LucideIcon> = {
    home: Home, inbox: Inbox, 'layout-grid': LayoutGrid, package: Package, users: Users, workflow: Workflow, 'user-cog': UserCog,
    'toggle-right': ToggleRight, 'scroll-text': ScrollText, 'app-window': AppWindow, globe: Globe, 'shield-alert': ShieldAlert,
    'badge-check': BadgeCheck, image: Image, 'flask-conical': FlaskConical, layers: Layers, megaphone: Megaphone, mail: Mail, video: Video, archive: Archive, 'key-round': KeyRound,
};

export function Icon({ name, className }: { name: string; className?: string }) {
    const C = map[name] ?? Layers;
    return <C className={className} />;
}
export const iconNames = Object.keys(map);
