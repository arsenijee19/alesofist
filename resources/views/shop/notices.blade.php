@if($errors->any())
<div class="notice-wrap"><div role="alert" class="notice error">{{ $errors->first() }}</div></div>
@endif
@if(session('success'))
<div class="notice-wrap"><div role="status" class="notice">{{ session('success') }}</div></div>
@endif
