import { Link } from '@inertiajs/react';
import { usePage } from '@inertiajs/react';
import { LayoutGrid, Users, ShoppingCart, FileText, CreditCard, BarChart3, Truck, Shield, Lock, UserCog, ShieldCheck, Inbox, Bell, Trash2 } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { usePermissions } from '@/hooks/use-permissions';
import { dashboard } from '@/routes';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'ড্যাশবোর্ড',
        href: dashboard(),
        icon: LayoutGrid,
        permissions: ['view_dashboard'],
    },
    {
        title: 'পার্টি',
        href: '/party',
        icon: Users,
        permissions: ['view_parties'],
    },
    {
        title: 'ক্রয় অর্ডার',
        href: '/po',
        icon: ShoppingCart,
        permissions: ['view_products'],
    },
    {
        title: 'চালান',
        href: '/chalans',
        icon: Truck,
        permissions: ['view_challans'],
    },
    {
        title: 'চালান (Invoice)',
        href: '/invoices',
        icon: FileText,
        permissions: ['view_invoices'],
    },
    {
        title: 'পেমেন্ট',
        href: '/payments',
        icon: BarChart3,
        permissions: ['view_payments'],
    },
    {
        title: 'রিপোর্ট',
        href: '/report',
        icon: BarChart3,
        children: [
            { title: 'ক্রয় রিপোর্ট', href: '/report/purchase', icon: ShoppingCart, permissions: ['view_purchase_reports'] },
            { title: 'চালান রিপোর্ট', href: '/report/challan', icon: Truck, permissions: ['view_challan_reports'] },
            { title: 'ইনভয়েস রিপোর্ট', href: '/report/invoice', icon: FileText, permissions: ['view_invoice_reports'] },
            { title: 'পেমেন্ট রিপোর্ট', href: '/report/payment', icon: CreditCard, permissions: ['view_payment_reports'] },
        ],
    },
    {
        title: 'নিরাপত্তা',
        href: editSecurity(),
        icon: ShieldCheck,
    },
    {
        title: 'ইমেইল',
        href: '/emails',
        icon: Inbox,
        permissions: ['view_emails'],
    },
    {
        title: 'নোটিফিকেশন',
        href: '/notifications',
        icon: Bell,
    },
    {
        title: 'ট্র্যাশ',
        href: '/trash',
        icon: Trash2,
        permissions: ['view_trash'],
    },
];

const adminNavItems: NavItem[] = [
    {
        title: 'ব্যবহারকারী',
        href: '/admin/users',
        icon: UserCog,
        permissions: ['view_users'],
    },
    {
        title: 'ভূমিকা',
        href: '/admin/roles',
        icon: Shield,
        permissions: ['view_roles'],
    },
    {
        title: 'অনুমতি',
        href: '/admin/permissions',
        icon: Lock,
        permissions: ['view_permissions'],
    },
];

const footerNavItems: NavItem[] = [
    // {
    //     title: 'Repository',
    //     href: 'https://github.com/laravel/react-starter-kit',
    //     icon: FolderGit2,
    // },
    // {
    //     title: 'Documentation',
    //     href: 'https://laravel.com/docs/starter-kits#react',
    //     icon: BookOpen,
    // },
];

export function AppSidebar() {
    const { can } = usePermissions();
    const unreadCount = Number(usePage().props.notification_unread_count ?? 0);

    /** Drop entries the user may not open, and groups left without children. */
    const allowed = (items: NavItem[]): NavItem[] =>
        items
            .filter((item) => !item.permissions || can(...item.permissions))
            .map((item) =>
                item.children
                    ? { ...item, children: allowed(item.children) }
                    : item,
            )
            .filter((item) => !item.children || item.children.length > 0);

    const visibleMainItems = allowed(mainNavItems).map((item) =>
        item.href === '/notifications' && unreadCount > 0
            ? { ...item, badge: unreadCount }
            : item,
    );
    const visibleAdminItems = allowed(adminNavItems);

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={visibleMainItems} />
                {visibleAdminItems.length > 0 && (
                    <NavMain items={visibleAdminItems} />
                )}
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
