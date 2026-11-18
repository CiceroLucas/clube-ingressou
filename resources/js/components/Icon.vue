<script setup lang="ts">
import type { Component } from 'vue';
import {
    Armchair, ArrowLeft, ArrowRight, Bell, CalendarDays, Check,
    ChevronDown, ChevronLeft, ChevronRight, CircleHelp, Clock3,
    CreditCard, Download, ExternalLink, Film, Gift, LayoutGrid,
    LogOut, MapPin, Menu, Plus, Popcorn, QrCode, RefreshCw,
    Search, ShieldCheck, SlidersHorizontal, Sparkles, Star,
    Ticket, UserRound, X,
} from '@lucide/vue';

withDefaults(defineProps<{ name: string; size?: number | string }>(), { size: 20 });

// Explicit imports keep unused Lucide icons out of the production bundle.
const icons: Record<string, Component> = {
    grid: LayoutGrid,
    film: Film,
    ticket: Ticket,
    card: CreditCard,
    gift: Gift,
    arrow: ArrowRight,
    left: ArrowLeft,
    chevron: ChevronRight,
    'chevron-left': ChevronLeft,
    down: ChevronDown,
    search: Search,
    bell: Bell,
    help: CircleHelp,
    logout: LogOut,
    sparkles: Sparkles,
    clock: Clock3,
    star: Star,
    pin: MapPin,
    calendar: CalendarDays,
    check: Check,
    close: X,
    plus: Plus,
    qr: QrCode,
    popcorn: Popcorn,
    refresh: RefreshCw,
    shield: ShieldCheck,
    external: ExternalLink,
    menu: Menu,
    filter: SlidersHorizontal,
    download: Download,
    user: UserRound,
    seat: Armchair,
};
</script>

<template>
    <component :is="icons[name] ?? Ticket" :size="size" :stroke-width="1.65" aria-hidden="true" focusable="false" />
</template>
