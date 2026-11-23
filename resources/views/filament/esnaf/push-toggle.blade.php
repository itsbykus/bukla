{{-- "Bildirimleri aç / kapat" (user menu): browser permission, service worker, push subscription → POST/DELETE /panel/push. --}}
<script id="bukla-push">
    window.buklaPush = (() => {
        const key = @js(config('services.webpush.public_key'));
        const text = @js(__('panel.notifications.push'));
        const headers = { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) };
        const tell = (message, status) => new FilamentNotification().title(message)[status]().send();
        const supported = () => 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
        const keyBytes = () => {
            const base64 = (key + '='.repeat((4 - key.length % 4) % 4)).replace(/-/g, '+').replace(/_/g, '/');
            return Uint8Array.from(atob(base64), (c) => c.charCodeAt(0));
        };

        return {
            async enable() {
                if (! supported()) return tell(text.unsupported, 'warning');
                if (await Notification.requestPermission() !== 'granted') return tell(text.denied, 'warning');
                try {
                    const registration = await navigator.serviceWorker.register('/sw.js');
                    await navigator.serviceWorker.ready;
                    const subscription = await registration.pushManager.getSubscription()
                        ?? await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes() });
                    const response = await fetch(@js(route('push.store')), { method: 'POST', headers, body: JSON.stringify(subscription) });
                    if (! response.ok) throw new Error(response.status);
                    tell(text.enabled, 'success');
                } catch (e) {
                    tell(text.failed, 'danger');
                }
            },
            async disable() {
                const registration = supported() ? await navigator.serviceWorker.getRegistration('/') : null;
                const subscription = registration ? await registration.pushManager.getSubscription() : null;
                if (subscription) {
                    await fetch(@js(route('push.destroy')), { method: 'DELETE', headers, body: JSON.stringify({ endpoint: subscription.endpoint }) });
                    await subscription.unsubscribe();
                }
                tell(text.disabled, 'success');
            },
        };
    })();
</script>
