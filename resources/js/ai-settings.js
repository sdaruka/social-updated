export default function aiProvider(providerName, initialStatus) {
    return {
        provider: providerName,
        isActive: initialStatus,
        isLoading: false,
        modelsLoading: false,

        toggleStatus(event) {
            this.isLoading = true;
            // Optimistic update? No, let's wait for server to ensure single-active rule is respected.
            // Actually, we should prevent checkbox from changing state until confirmed, but x-model forces it.
            // We can rely on the server response to reset it if failed.

            // The checkbox checked state is already updated by browser.
            const newState = this.isActive;  // x-model updates this before @change fires usually
            // Wait, @change fires after update. So `this.isActive` is the NEW state.

            axios.post('/admin/ai-settings/toggle', {
                provider: this.provider,
                is_active: this.isActive
            })
                .then(response => {
                    if (response.data.success) {
                        // Success. If we activated, others might have been deactivated.
                        // Ideally we should reload the page OR emit an event to other components.
                        // simpler: reload page if activated, to show fresh state of others?
                        // User asked for AJAX to avoid reload.
                        // We can emit a window event 'ai-provider-activated'
                        if (this.isActive) {
                            window.dispatchEvent(new CustomEvent('ai-provider-activated', { detail: { provider: this.provider } }));
                        }
                    } else {
                        // Revert
                        this.isActive = !this.isActive;
                        window.showToast('Failed to update status.', 'error');
                    }
                })
                .catch(error => {
                    console.error(error);
                    this.isActive = !this.isActive;
                    window.showToast('Error updating status.', 'error');
                })
                .finally(() => {
                    this.isLoading = false;
                });
        },

        init() {
            // Listen for other activations
            window.addEventListener('ai-provider-activated', (e) => {
                if (e.detail.provider !== this.provider) {
                    this.isActive = false;
                }
            });
        },

        fetchModels() {
            const apiKeyInput = this.$refs.apiKeyInput;
            const modelSelect = this.$refs.modelSelect;

            this.modelsLoading = true;

            axios.post('/admin/ai-settings/fetch-models', {
                provider: this.provider,
                api_key: apiKeyInput.value
            })
                .then(response => {
                    if (response.data.success) {
                        // clear current options
                        modelSelect.innerHTML = '';

                        if (response.data.models.length === 0) {
                            const opt = document.createElement('option');
                            opt.text = "No models found";
                            modelSelect.add(opt);
                        } else {
                            response.data.models.forEach(model => {
                                const opt = document.createElement('option');
                                opt.value = model;
                                opt.text = model;
                                modelSelect.add(opt);
                            });
                        }

                        window.showToast('Models refreshed successfully!', 'success');
                    } else {
                        window.showToast('Error: ' + response.data.error, 'error');
                    }
                })
                .catch(error => {
                    console.error(error);
                    window.showToast('Failed to fetch models: ' + (error.response?.data?.message || error.message), 'error');
                })
                .finally(() => {
                    this.modelsLoading = false;
                });
        }
    }
}
