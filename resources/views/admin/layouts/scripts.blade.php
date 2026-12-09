<script src="{{ asset('assets/js/perfect-scrollbar.min.js') }}"></script>
<script defer src="{{ asset('assets/js/popper.min.js') }}"></script>
<script defer src="{{ asset('assets/js/tippy-bundle.umd.min.js') }}"></script>

<script defer src="{{ asset('assets/js/sweetalert.min.js') }}"></script>
<script src="{{ asset('assets/js/alpine-collaspe.min.js') }}"></script>
<script src="{{ asset('assets/js/alpine-persist.min.js') }}"></script>
<script defer src="{{ asset('assets/js/alpine-ui.min.js') }}"></script>
<script defer src="{{ asset('assets/js/alpine-focus.min.js') }}"></script>
<script defer src="{{ asset('assets/js/alpine.min.js') }}"></script>
<script src="{{ asset('assets/js/custom.js') }}?v={{ filemtime(public_path('assets/js/custom.js')) }}"></script>

<script>
    window.showToast = function (message, type = 'success') {
        if (typeof window.Swal === 'undefined') return;
        const Toast = window.Swal.mixin({
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 3000,
            timerProgressBar: true,
            padding: '10px 16px',
            didOpen: (toast) => {
                toast.addEventListener('mouseenter', window.Swal.stopTimer);
                toast.addEventListener('mouseleave', window.Swal.resumeTimer);
            }
        });
        Toast.fire({
            icon: type,
            title: message
        });
    };

    document.addEventListener('DOMContentLoaded', function () {
        // Auto-show toast for Laravel session flash messages
        @if(session('success'))
            window.showToast(@json(session('success')), 'success');
        @endif
        @if(session('error'))
            window.showToast(@json(session('error')), 'error');
        @endif
        @if(session('warning'))
            window.showToast(@json(session('warning')), 'warning');
        @endif
        @if(session('info'))
            window.showToast(@json(session('info')), 'info');
        @endif

        // Global SweetAlert2 delete confirmation for all DELETE forms
        document.querySelectorAll('form').forEach(function (form) {
            const methodInput = form.querySelector('input[name="_method"][value="DELETE"], input[name="_method"][value="delete"]');
            if (methodInput || form.classList.contains('delete-form')) {
                const confirmText = form.getAttribute('data-confirm') || 'This record will be permanently deleted!';
                form.removeAttribute('onsubmit');
                form.addEventListener('submit', function (e) {
                    if (form.dataset.confirmed === 'true') return;
                    e.preventDefault();
                    if (typeof window.Swal === 'undefined') {
                        if (confirm(confirmText)) {
                            form.dataset.confirmed = 'true';
                            form.submit();
                        }
                        return;
                    }
                    window.Swal.fire({
                        icon: 'warning',
                        title: 'Are you sure?',
                        text: confirmText,
                        showCancelButton: true,
                        confirmButtonColor: '#e7515a',
                        cancelButtonColor: '#888ea8',
                        confirmButtonText: 'Yes, delete it!',
                        cancelButtonText: 'Cancel',
                        padding: '2em',
                    }).then(function (result) {
                        if (result.isConfirmed) {
                            form.dataset.confirmed = 'true';
                            form.submit();
                        }
                    });
                });
            }
        });
    });
</script>

@stack('page-scripts')