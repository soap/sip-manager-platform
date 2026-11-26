<script setup lang="ts">
import { Head, router, setLayoutProps, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import SoftphoneDeviceController from '@/actions/App/Modules/Softphone/Http/Controllers/SoftphoneDeviceController';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes/tenant';
import { index } from '@/routes/tenant/softphone-devices';

type SoftphoneDevice = {
    id: string;
    device_name: string;
    platform: string;
    app_version: string | null;
    os_version: string | null;
    status: 'active' | 'revoked';
    user: { name: string; email: string } | null;
    extension: { extension_number: string; display_name: string } | null;
    last_seen_at: string | null;
    revoked_at: string | null;
};

defineProps<{
    devices: SoftphoneDevice[];
}>();

const page = usePage();
const tenant = computed(() => page.props.tenant!);

setLayoutProps({
    breadcrumbs: [
        {
            title: tenant.value.name,
            href: dashboard({ tenant: tenant.value.slug }),
        },
        {
            title: 'Softphone devices',
            href: index({ tenant: tenant.value.slug }),
        },
    ],
});

const formatter = new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
});

const formatDate = (value: string | null, empty: string): string =>
    value ? formatter.format(new Date(value)) : empty;

function revoke(device: SoftphoneDevice): void {
    if (
        !confirm(
            `Sign out "${device.device_name}"${device.user ? ` of ${device.user.name}` : ''}? The app stops getting its SIP account. Devices share the extension's SIP password, so rotate it too if the phone is lost.`,
        )
    ) {
        return;
    }

    router.visit(
        SoftphoneDeviceController.destroy({
            tenant: tenant.value.slug,
            device: device.id,
        }),
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head title="Softphone devices" />

    <div class="flex flex-1 flex-col gap-6 p-4">
        <Heading
            title="Softphone devices"
            description="Phones where members signed in to the softphone app. Give a member an extension on the Extensions page; their app then gets its SIP account."
        />

        <div class="overflow-x-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="px-4 py-2 font-medium">Device</th>
                        <th class="px-4 py-2 font-medium">User</th>
                        <th class="px-4 py-2 font-medium">Extension</th>
                        <th class="px-4 py-2 font-medium">App</th>
                        <th class="px-4 py-2 font-medium">Last seen</th>
                        <th class="px-4 py-2 font-medium">Status</th>
                        <th class="px-4 py-2" />
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="devices.length === 0">
                        <td
                            colspan="7"
                            class="px-4 py-6 text-center text-muted-foreground"
                        >
                            No one has signed in to the softphone app yet.
                        </td>
                    </tr>
                    <tr
                        v-for="device in devices"
                        :key="device.id"
                        class="border-t"
                    >
                        <td class="px-4 py-2">
                            <div class="font-medium">
                                {{ device.device_name }}
                            </div>
                            <div class="text-xs text-muted-foreground">
                                <span class="capitalize">{{
                                    device.platform
                                }}</span>
                                <template v-if="device.os_version">
                                    · {{ device.os_version }}</template
                                >
                            </div>
                        </td>
                        <td class="px-4 py-2">
                            <template v-if="device.user">
                                <div>{{ device.user.name }}</div>
                                <div class="text-xs text-muted-foreground">
                                    {{ device.user.email }}
                                </div>
                            </template>
                            <span v-else class="text-muted-foreground">—</span>
                        </td>
                        <td class="px-4 py-2">
                            <span
                                v-if="device.extension"
                                class="font-mono font-medium"
                                >{{ device.extension.extension_number }}</span
                            >
                            <span v-else class="text-muted-foreground">—</span>
                        </td>
                        <td class="px-4 py-2 font-mono text-xs">
                            {{ device.app_version ?? '—' }}
                        </td>
                        <td class="px-4 py-2">
                            {{ formatDate(device.last_seen_at, 'Never') }}
                        </td>
                        <td class="px-4 py-2">
                            <Badge
                                v-if="device.status === 'active'"
                                variant="secondary"
                                >Active</Badge
                            >
                            <Badge
                                v-else
                                variant="outline"
                                :title="formatDate(device.revoked_at, '')"
                                >Signed out</Badge
                            >
                        </td>
                        <td class="px-4 py-2 text-right">
                            <Button
                                v-if="device.status === 'active'"
                                size="sm"
                                variant="ghost"
                                class="text-destructive"
                                @click="revoke(device)"
                                >Sign out</Button
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
