<script setup lang="ts">
import { useOrielField } from '@orielphp/vue3';
import { computed } from 'vue';

/**
 * The Vue half of `App\Schema\AddressField`, registered as `playground:address` in
 * resources/js/lib/orielRegistry.ts. Unlike PlaygroundStatCard, which only receives props, a field
 * must bind, and `useOrielField()` is the exported contract that lets an application do so without
 * reaching into the form.
 *
 * It holds one value, an object of parts, under one name, so the inputs carry no `name` of their
 * own: the reader edits a part and the component writes the whole object back. Laravel reports a
 * per-part failure under a dotted child key (`address.postcode`), and the form context aggregates
 * those into `errors`.
 */
type Address = Record<string, string>;

const props = defineProps<{
    name?: string;
    label?: string;
    helperText?: string;
    default?: Address;
    countries?: Record<string, string>;
}>();

const { model, errors, validate } = useOrielField<Address>(
    () => props.name,
    props.default ?? {},
);

const countryOptions = computed(() => Object.entries(props.countries ?? {}));

const describedBy = computed(() =>
    errors.value.length > 0 ? `${props.name}-errors` : undefined,
);

// Mirrors every core field: a message alone reaches a screen reader only as text, so the control
// states its own invalid state too. `undefined` rather than `false`, so the attribute is absent
// when valid.
const invalid = computed(() => (errors.value.length > 0 ? true : undefined));

function update(part: string, value: string): void {
    model.value = { ...model.value, [part]: value };
}
</script>

<template>
    <div data-slot="playground-address" class="flex flex-col gap-2">
        <span class="text-sm font-medium">{{ label }}</span>
        <p v-if="helperText" class="text-sm text-muted-foreground">
            {{ helperText }}
        </p>

        <div class="grid gap-3 sm:grid-cols-2">
            <label class="flex flex-col gap-1 text-sm sm:col-span-2">
                <span class="text-muted-foreground">Street</span>
                <input
                    data-slot="playground-address-street"
                    class="h-9 rounded-md border border-input bg-transparent px-3 py-1 text-base shadow-xs md:text-sm"
                    :value="model.street ?? ''"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                    @input="
                        update(
                            'street',
                            ($event.target as HTMLInputElement).value,
                        )
                    "
                    @blur="validate"
                />
            </label>

            <label class="flex flex-col gap-1 text-sm">
                <span class="text-muted-foreground">City</span>
                <input
                    data-slot="playground-address-city"
                    class="h-9 rounded-md border border-input bg-transparent px-3 py-1 text-base shadow-xs md:text-sm"
                    :value="model.city ?? ''"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                    @input="
                        update(
                            'city',
                            ($event.target as HTMLInputElement).value,
                        )
                    "
                    @blur="validate"
                />
            </label>

            <label class="flex flex-col gap-1 text-sm">
                <span class="text-muted-foreground">Postcode</span>
                <input
                    data-slot="playground-address-postcode"
                    class="h-9 rounded-md border border-input bg-transparent px-3 py-1 text-base shadow-xs md:text-sm"
                    :value="model.postcode ?? ''"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                    @input="
                        update(
                            'postcode',
                            ($event.target as HTMLInputElement).value,
                        )
                    "
                    @blur="validate"
                />
            </label>

            <label class="flex flex-col gap-1 text-sm sm:col-span-2">
                <span class="text-muted-foreground">Country</span>
                <select
                    data-slot="playground-address-country"
                    class="h-9 rounded-md border border-input bg-transparent px-3 py-1 text-base shadow-xs md:text-sm"
                    :value="model.country ?? ''"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                    @change="
                        update(
                            'country',
                            ($event.target as HTMLSelectElement).value,
                        )
                    "
                    @blur="validate"
                >
                    <option value="">Select a country</option>
                    <option
                        v-for="[code, title] in countryOptions"
                        :key="code"
                        :value="code"
                    >
                        {{ title }}
                    </option>
                </select>
            </label>
        </div>

        <!--
          Every failure the field owns, its own key and dotted children alike, as errorsFor()
          aggregates them.
        -->
        <ul
            v-if="errors.length"
            :id="`${name}-errors`"
            data-slot="playground-address-errors"
            class="flex flex-col gap-1 text-sm text-destructive"
        >
            <li v-for="message in errors" :key="message">{{ message }}</li>
        </ul>
    </div>
</template>
