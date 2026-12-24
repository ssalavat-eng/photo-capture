const $studentIdInput = $("#studentIdInput");
const $btnSearchStudent = $("#btnSearchStudent");
const $searchResult = $("#searchResult");
const $studentData = $("#studentData");
const $btnCheckHKC = $("#btnCheckHKC");
const $hkcPhotoPlaceholder = $('#hkcPhotoPlaceholder');
const $hkcPhotoImg = $('#hkcPhotoImg');

$searchResult.hide();

$btnSearchStudent.on("click", function(){
    const searchStudent = async () => {

        $btnSearchStudent.prop("disabled", true);
        $btnSearchStudent.html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Loading...');

        const studentId = $studentIdInput.val();
        const online = await checkOnlineStatus();

        if (!online) {
            showToast('error', 'Error! No internet connection!!!');
            return;
        }
        $studentData.html("");
        overlay.show();
        $hkcPhotoImg.addClass('d-none');
        $hkcPhotoPlaceholder.removeClass('d-none');
        $hkcPhotoPlaceholder.text('No photo. Click check.');

        stopCamera();
        currentFacingMode = isMobileDevice ? 'environment' : 'user';
        $cameraStream.addClass('d-none');
        $faceOverlay.addClass('d-none'); // Ensure overlay resets
        $guideText.addClass('d-none');   // Ensure text resets
        $btnSwitchCamera.addClass('d-none');
        $zoomControlWrapper.addClass('d-none');
        $capturedPhotoImg.addClass('d-none').attr('src', '');
        $newPhotoPlaceholder.removeClass('d-none');
        $btnCapturePhoto.addClass('d-none');
        $btnRetakePhoto.addClass('d-none');
        $btnInitiatePhoto.removeClass('d-none');

        $.post($(location).attr('href'), {hkSearch: "doIt", studentId: studentId})
            .done((data) => {
                overlay.hide();
                if (typeof data === 'object') {
                    if (parseInt(data.status, 10) === 1) {
                        showToast('success', 'Success!');
                        $studentData.html(`<h5><strong>${data.student}</strong></h5>`);
                        $searchResult.show();
                    } else {
                        showToast('error', data.msg);
                    }
                } else {
                    showToast('error', 'Error! Server returned strange response!');
                }
            }, "json")
            .fail(() => {
                overlay.hide();
                showToast('error', 'Error! Failed to connect the server!');
            });
        $btnSearchStudent.prop("disabled", false);
        $btnSearchStudent.html('Search');

    }
    void searchStudent();
});


// get picture from the HikCentral
$btnCheckHKC.on("click",function(){
    const fetchPhoto = async () => {

        $btnCheckHKC.prop("disabled", true);
        $btnCheckHKC.html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Loading...');

        const online = await checkOnlineStatus();

        if (!online) {
            showToast('error', 'Error! No internet connection!!!');
            // Reset button if offline
            $btnCheckHKC.prop("disabled", false);
            $btnCheckHKC.html('Check Photo in HKC');
            return;
        }
        const studentId = $studentIdInput.val().trim();
        overlay.show();

        $.post($(location).attr('href'), {hkFetchPhoto: "doIt", studentId: studentId})
            .done((data) => {
                overlay.hide();
                if (typeof data === 'object') {
                    if (parseInt(data.status, 10) === 1) {
                        showToast('success', 'Success!');
                        const hasPhoto = data.photo !== '' && data.photo !== 'null' && data.photo !== null;
                        if (hasPhoto) {
                            $hkcPhotoPlaceholder.addClass('d-none');
                            $hkcPhotoImg.attr('src', 'data:image/jpeg;base64,' + data.photo);
                            $hkcPhotoImg.removeClass('d-none');
                        } else {
                            $hkcPhotoImg.addClass('d-none');
                            $hkcPhotoPlaceholder.removeClass('d-none');
                            $hkcPhotoPlaceholder.text("Photo not found");
                        }
                    } else {
                        showToast('error', data.msg);
                        $hkcPhotoImg.addClass('d-none');
                        $hkcPhotoPlaceholder.removeClass('d-none');
                        $hkcPhotoPlaceholder.text("Photo not found");
                    }
                } else {
                    showToast('error', 'Error! Server returned strange response!');
                }
            }, "json")
            .fail(() => {
                overlay.hide();
                showToast('error', 'Error! Failed to connect the server!');
            }).always(() => {
            $btnCheckHKC.prop("disabled", false);
            $btnCheckHKC.html('Check Photo in HKC');
        });

    }
    void fetchPhoto();

});


let videoStream = null;
const isMobileDevice = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent);
let currentFacingMode = isMobileDevice ? 'environment' : 'user';

let currentZoom = 1.0;
let supportsHardwareZoom = false;

const $btnInitiatePhoto = $('#btnInitiatePhoto');
const $btnCapturePhoto = $('#btnCapturePhoto');
const $btnRetakePhoto = $('#btnRetakePhoto');
const $btnSwitchCamera = $('#btnSwitchCamera');

const $cameraStream = $('#cameraStream');
const $capturedPhotoImg = $('#capturedPhotoImg');
const $newPhotoPlaceholder = $('#newPhotoPlaceholder');
const $faceOverlay = $('#faceOverlay');
const $guideText = $('#guideText');

const $zoomControlWrapper = $('#zoomControlWrapper');
const $cameraZoomSlider = $('#cameraZoomSlider');
const $zoomValueLabel = $('#zoomValueLabel');

const photoCanvas = document.getElementById('photoCanvas');
const ctx = photoCanvas.getContext('2d');

async function applyZoom(zoomValue) {
    currentZoom = parseFloat(zoomValue);
    $zoomValueLabel.text(currentZoom.toFixed(1) + 'x');

    const isFrontCam = (currentFacingMode === 'user');
    const mirrorTransform = isFrontCam ? 'scaleX(-1)' : '';

    if (supportsHardwareZoom && videoStream) {
        const track = videoStream.getVideoTracks()[0];
        try {
            await track.applyConstraints({ advanced: [{ zoom: currentZoom }] });
            // Hardware lens handles zoom; CSS only handles mirroring
            $cameraStream.css('transform', mirrorTransform || 'none');
            return;
        } catch (e) {
            // Fall through to digital sensor-crop zoom if device rejects constraint
            supportsHardwareZoom = false;
        }
    }

    // Digital fallback: scale live video preview cleanly inside overflow:hidden box
    const scaleTransform = `scale(${currentZoom})`;
    $cameraStream.css('transform', `${mirrorTransform} ${scaleTransform}`.trim());
}

async function updateCameraSwitchVisibility() {
    if (!navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) return;
    try {
        const devices = await navigator.mediaDevices.enumerateDevices();
        const videoInputs = devices.filter(device => device.kind === 'videoinput');
        if (videoInputs.length > 1) {
            $btnSwitchCamera.removeClass('d-none');
        } else {
            $btnSwitchCamera.addClass('d-none');
        }
    } catch (e) {
        $btnSwitchCamera.addClass('d-none');
    }
}

// Function to start the webcam
async function startCamera() {

    stopCamera();

    try {
        // Request camera access (facingMode user = front camera/webcam)
        videoStream = await navigator.mediaDevices.getUserMedia({
            video: {
                facingMode: { ideal: currentFacingMode },
                width: { ideal: 3840 },
                height: { ideal: 2160 }
            },
            audio: false
        });

        // Feed the stream into the video element
        const videoEl = $cameraStream.get(0);
        videoEl.srcObject = videoStream;

        const track = videoStream.getVideoTracks()[0];
        const capabilities = (track && track.getCapabilities) ? track.getCapabilities() : {};

        // Enable continuous autofocus if supported by the rear lens
        if (capabilities.focusMode && capabilities.focusMode.includes('continuous')) {
            try {
                await track.applyConstraints({ advanced: [{ focusMode: 'continuous' }] });
            } catch (e) { /* Ignore if unsupported */ }
        }

        // Default to 1.6x on rear camera (balances framing distance and sharpness)
        const defaultZoom = (currentFacingMode === 'environment') ? 1.6 : 1.0;

        if (capabilities.zoom) {
            supportsHardwareZoom = true;
            const minZ = capabilities.zoom.min || 1;
            const maxZ = Math.min(capabilities.zoom.max || 3.5, 3.5);
            const stepZ = capabilities.zoom.step || 0.1;

            $cameraZoomSlider.attr({ min: minZ, max: maxZ, step: stepZ });
            const clampedZoom = Math.min(Math.max(defaultZoom, minZ), maxZ);
            $cameraZoomSlider.val(clampedZoom);
            await applyZoom(clampedZoom);
        } else {
            supportsHardwareZoom = false;
            $cameraZoomSlider.attr({ min: 1, max: 3, step: 0.1 }).val(defaultZoom);
            await applyZoom(defaultZoom);
        }

        // Update UI visibility
        $newPhotoPlaceholder.addClass('d-none');
        $capturedPhotoImg.addClass('d-none');
        $cameraStream.removeClass('d-none');
        $faceOverlay.removeClass('d-none'); // Show overlay
        $guideText.removeClass('d-none');   // Show text
        $zoomControlWrapper.removeClass('d-none');

        $btnInitiatePhoto.addClass('d-none');
        $btnRetakePhoto.addClass('d-none');
        $btnCapturePhoto.removeClass('d-none');

        // Check if device has multiple cameras now that permission is granted
        await updateCameraSwitchVisibility();

    } catch (err) {
        console.error('Camera access error:', err);
        const msg = 'Could not access the camera. Please check browser permissions.';
        if (typeof showToast === 'function') {
            showToast('error', msg);
        } else {
            alert(msg);
        }
    }
}

// Function to stop the webcam to prevent background usage
function stopCamera() {
    if (videoStream) {
        videoStream.getTracks().forEach(track => track.stop());
        videoStream = null;
    }
}

// Zoom slider listener
$cameraZoomSlider.on('input', function () {
    applyZoom($(this).val());
});

// Event Listeners for starting the camera
$btnInitiatePhoto.on('click', startCamera);
$btnRetakePhoto.on('click', startCamera);

// Switch between front and back cameras
$btnSwitchCamera.on('click', function () {
    currentFacingMode = (currentFacingMode === 'user') ? 'environment' : 'user';
    startCamera();
});

// Event Listener for taking the photo
$btnCapturePhoto.on('click', async function() {

    const studentId = $studentIdInput.val().trim();
    if (!studentId) {
        const msg = 'შეიყვანეთ სტუდენტის ID' : 'Please enter a Student ID first.';
        typeof showToast === 'function' ? showToast('error', msg) : alert(msg);
        return;
    }

    const originalBtnHTML = $(this).html();
    $(this).prop("disabled", true);
    $(this).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Processing...');

    const videoEl = $cameraStream.get(0);
    let drawSource = videoEl;
    let srcW = videoEl.videoWidth;
    let srcH = videoEl.videoHeight;
    let photoBitmap = null;

    // 1. Try capturing a full-resolution still photo via ImageCapture API before stopping stream
    const track = videoStream ? videoStream.getVideoTracks()[0] : null;
    if (track && 'ImageCapture' in window) {
        try {
            const imageCapture = new ImageCapture(track);
            const photoBlob = await imageCapture.takePhoto();
            photoBitmap = await createImageBitmap(photoBlob);
            drawSource = photoBitmap;
            srcW = photoBitmap.width;
            srcH = photoBitmap.height;
        } catch (e) {
            // Fall back to high-res video frame if takePhoto() is unsupported on this lens
            console.warn('ImageCapture fallback to video frame:', e);
        }
    }

    const targetWidth = 600;
    const targetHeight = 800;
    const targetRatio = targetWidth / targetHeight;
    const srcRatio = srcW / srcH;

    let baseCropWidth = srcW;
    let baseCropHeight = srcH;

    if (srcRatio > targetRatio) {
        baseCropWidth = srcH * targetRatio;
    } else {
        baseCropHeight = srcW / targetRatio;
    }

    // 2. If using digital zoom fallback, tighten the crop window from the Full HD sensor
    const effectiveDigitalZoom = supportsHardwareZoom ? 1.0 : currentZoom;
    const sourceWidth = baseCropWidth / effectiveDigitalZoom;
    const sourceHeight = baseCropHeight / effectiveDigitalZoom;
    const sourceX = (srcW - sourceWidth) / 2;
    const sourceY = (srcH - sourceHeight) / 2;

    // Un-mirror horizontally before drawing to canvas so output image is orientally correct
    ctx.save();
    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = 'high';

    if (currentFacingMode === 'user') {
        ctx.translate(targetWidth, 0);
        ctx.scale(-1, 1);
    }

    ctx.drawImage(
        drawSource,
        sourceX, sourceY, sourceWidth, sourceHeight,
        0, 0, targetWidth, targetHeight
    );
    ctx.restore();

    if (photoBitmap) {
        photoBitmap.close();
    }

    // Export at 0.92 JPEG quality for crisp facial details
    const base64Data = photoCanvas.toDataURL('image/jpeg', 0.92);

    // Provide instant UI feedback: Show captured image, hide camera stream
    $capturedPhotoImg.attr('src', base64Data).removeClass('d-none');
    $cameraStream.addClass('d-none');
    $faceOverlay.addClass('d-none'); // Hide overlay on capture
    $guideText.addClass('d-none');   // Hide text on capture
    $btnSwitchCamera.addClass('d-none');
    $zoomControlWrapper.addClass('d-none');

    // Stop camera feed to save resources
    stopCamera();

    // Send payload to PHP Backend
    try {

        const formData = new FormData();
        formData.append('hkUploadPhoto', 'doIt');
        formData.append('studentId', studentId);
        formData.append('image', base64Data);

        const response = await fetch($(location).attr('href'), {
            method: 'POST',
            body: formData
        });

        const result = await response.json();
        if (parseInt(result.status, 10) === 1) {
            const msg = 'Photo uploaded successfully!';
            typeof showToast === 'function' ? showToast('success', msg) : alert(msg);
        } else {
            const errMsg = result.msg || 'Upload failed';
            typeof showToast === 'function' ? showToast('error', errMsg) : alert(errMsg);
        }
    } catch (error) {
        typeof showToast === 'function'
            ? showToast('error', 'Upload failed: ' + error.message)
            : alert('Upload failed: ' + error.message);
    } finally {
        $(this).prop('disabled', false).html(originalBtnHTML);
        $btnCapturePhoto.addClass('d-none');
        $btnRetakePhoto.removeClass('d-none');
    }
});

// VERY IMPORTANT: Stop the camera if the user closes the modal without capturing!
$('#userPhotoHKC').on('hidden.bs.modal', function () {
    stopCamera();
    currentFacingMode = isMobileDevice ? 'environment' : 'user';

    // Reset the UI back to its default state
    $cameraStream.addClass('d-none');
    $faceOverlay.addClass('d-none'); // Ensure overlay resets
    $guideText.addClass('d-none');   // Ensure text resets
    $btnSwitchCamera.addClass('d-none');
    $zoomControlWrapper.addClass('d-none');
    $capturedPhotoImg.addClass('d-none').attr('src', '');
    $newPhotoPlaceholder.removeClass('d-none');

    $btnCapturePhoto.addClass('d-none');
    $btnRetakePhoto.addClass('d-none');
    $btnInitiatePhoto.removeClass('d-none');
});
