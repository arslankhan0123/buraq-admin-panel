{{-- One editable section: expects $key, $def, $profile, $person. --}}
<section class="card pf-card tone-{{ $def['tone'] }}" id="{{ $key }}">
    <form method="POST" action="{{ route('admin.users.profile.section', [$person, $key]) }}" enctype="multipart/form-data">
        @csrf @method('PUT')
        <div class="pf-head"><x-icon :name="$def['icon']" /><h3>{{ $def['label'] }}</h3></div>
        <div class="pf-body">
            @if ($def['hint'])<p class="hint" style="margin:0 0 12px">{{ $def['hint'] }}</p>@endif
            <div class="form-grid">
                @foreach ($def['fields'] as $name => $fieldDef)
                    @php
                        [$label, $type] = $fieldDef;
                        $extra = $fieldDef[3] ?? [];
                        $raw = $profile->{$name};
                        $value = $raw instanceof \Illuminate\Support\Carbon ? $raw->format('Y-m-d') : $raw;
                    @endphp
                    @if ($type === 'file')
                        <div class="field span-2">
                            <label for="pf_{{ $key }}_{{ $name }}">{{ $label }}</label>
                            @if ($raw)
                                <div class="pf-file">
                                    <a href="{{ route('admin.users.profile.file', [$person, $name]) }}"><x-icon name="download" /> Download current file</a>
                                    <label class="checkbox"><input type="checkbox" name="remove_{{ $name }}" value="1"> Remove</label>
                                </div>
                            @endif
                            <input id="pf_{{ $key }}_{{ $name }}" name="{{ $name }}" type="file" class="input" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx">
                            @error($name)<span class="error">{{ $message }}</span>@enderror
                        </div>
                    @else
                        <x-field :name="$name" :id="'pf_'.$key.'_'.$name" :label="$label" :type="$type" :value="$value" :options="$extra['options'] ?? null" :span="$extra['span'] ?? false" :hint="$extra['hint'] ?? null" :rows="$extra['rows'] ?? 3" />
                    @endif
                @endforeach
            </div>
            <div class="pf-actions"><button class="btn btn-primary btn-sm"><x-icon name="check" /> Save</button></div>
        </div>
    </form>
</section>
