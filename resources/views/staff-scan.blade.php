@extends('invoice-layout')
@section('title', 'Scan a label')
@section('content')
<nav><a href="{{ route('vendor.dashboard') }}">&larr; Dashboard</a></nav>
<h1>Scan an item label</h1>
<p>Use a camera or paste the staff link printed on the label.</p>
<video id="preview" width="320" muted playsinline hidden></video>
<button id="camera" type="button" hidden>Start camera</button>
<p role="status" id="status"></p>
<form method="post" action="{{ route('vendor.scan.resolve') }}">
    @csrf
    <label>Staff QR link or code<input required autocomplete="off" maxlength="512" name="label"></label>
    <button class="primary">Open ticket</button>
</form>
<script nonce="{{ Vite::cspNonce() }}">
    const camera = document.getElementById('camera');
    const video = document.getElementById('preview');
    const statusLine = document.getElementById('status');
    const input = document.querySelector('[name=label]');
    function stop() {
        video.srcObject?.getTracks().forEach(track => track.stop());
        video.srcObject = null;
        video.hidden = true;
        camera.textContent = 'Start camera';
    }
    window.addEventListener('pagehide', stop);
    camera.hidden = !window.BarcodeDetector || !navigator.mediaDevices?.getUserMedia;
    camera.onclick = async () => {
        if (video.srcObject) return stop();
        camera.disabled = true;
        try {
            const reader = new BarcodeDetector({formats:['qr_code']});
            video.srcObject = await navigator.mediaDevices.getUserMedia({video:{facingMode:'environment'}});
            video.hidden = false;
            await video.play();
            camera.disabled = false;
            camera.textContent = 'Stop camera';
            statusLine.textContent = 'Point the camera at the staff QR code.';
            while (video.srcObject) {
                const [code] = await reader.detect(video);
                if (code && video.srcObject) {
                    stop();
                    input.value = code.rawValue;
                    input.form.requestSubmit();
                    return;
                }
                await new Promise(resolve => setTimeout(resolve, 250));
            }
        } catch {
            stop();
            statusLine.textContent = 'Camera unavailable. Paste the staff link below.';
        } finally {
            camera.disabled = false;
        }
    };
</script>
@endsection
