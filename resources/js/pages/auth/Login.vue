<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';

// The demo's Sign in page (filamentphp/demo app/Filament/Pages/Auth/Login.php): the demo account filled in,
// Remember me on, one button. Signing in is optional here, so the page offers no register or reset link.
defineOptions({
    layout: {
        title: 'Sign in',
    },
});

defineProps<{
    email: string;
    password: string;
    status?: string;
}>();
</script>

<template>
    <Head title="Login" />

    <div
        v-if="status"
        class="mb-4 text-center text-sm font-medium text-green-600"
    >
        {{ status }}
    </div>

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <div class="grid gap-6">
            <div class="grid gap-2">
                <Label for="email"
                    ><span
                        >Email address<span
                            class="text-destructive"
                            aria-hidden="true"
                            >*</span
                        ></span
                    ></Label
                >
                <Input
                    id="email"
                    type="email"
                    name="email"
                    required
                    autofocus
                    autocomplete="email"
                    :default-value="email"
                    :aria-invalid="errors.email ? true : undefined"
                    aria-describedby="email-error"
                />
                <InputError id="email-error" :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="password"
                    ><span
                        >Password<span
                            class="text-destructive"
                            aria-hidden="true"
                            >*</span
                        ></span
                    ></Label
                >
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    autocomplete="current-password"
                    :default-value="password"
                    :aria-invalid="errors.password ? true : undefined"
                    aria-describedby="password-error"
                />
                <InputError id="password-error" :message="errors.password" />
            </div>

            <Label for="remember" class="flex items-center space-x-3">
                <Checkbox id="remember" name="remember" :default-value="true" />
                <span>Remember me</span>
            </Label>

            <Button
                type="submit"
                class="w-full"
                :disabled="processing"
                data-test="login-button"
            >
                <Spinner v-if="processing" />
                Sign in
            </Button>
        </div>
    </Form>
</template>
