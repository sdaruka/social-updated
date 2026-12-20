export function setupAiStore(Alpine) {

    Alpine.store('ai', {
        loading: false,
        suggestions: [],
        error: false,

        setLoading(state) {

            this.loading = state;
            if (state) {
                this.suggestions = [];
                this.error = false;
            }

        },

        setSuggestions(data) {

            this.loading = false;
            this.suggestions = data;
            this.error = false;

        },

        setError() {

            this.loading = false;
            this.error = true;

        }
    });

}
