<form method="POST" action="{{ $saveUrl }}" class="card pp-card">
    @csrf @method('PUT')
    <h3>Weekly availability</h3>
    <div class="pp-avail">
        @foreach (\App\Support\EmployeeProfileSections::DAYS as $k => $day)
            @php $key = 'availability_'.$k; $now = old($key, $profile->{$key}); @endphp
            <fieldset>
                <legend>{{ $day }}</legend>
                @foreach (['available' => 'Available', 'off' => 'Off', '' => 'Not set'] as $v => $l)
                    <label><input type="radio" name="{{ $key }}" value="{{ $v }}" @checked((string) $now === (string) $v)><span>{{ $l }}</span></label>
                @endforeach
                @error($key)<span class="error">{{ $message }}</span>@enderror
            </fieldset>
        @endforeach
    </div>
    <p class="hint">Days with a crew shift show as Scheduled on the Overview tab, whatever is set here.</p>
    <hr>
    <h3>Hours</h3>
    <div class="form-grid">
        @foreach (['availability_date', 'willing_hours', 'unable_hours', 'unable_days'] as $k)
            @include('admin.employees._field', ['name' => $k])
        @endforeach
    </div>
    @include('admin.employees._actions')
</form>
