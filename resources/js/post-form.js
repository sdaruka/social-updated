export default function postForm() {
    return {
        selectedAccounts: [],
        activeProviders: [],
        activeTab: 'general',
        general: {
            title: '',
            content: '',
            hashtags: '',
            tone: 'professional',
        },
        selectedMedia: [],
        postImmediately: false,
        youtubeThumbnail: null,
        tiktokCover: null,

        pickerMode: 'main', // 'main' or 'youtube_thumbnail'
        isSubmitting: false,
        validationError: null,
        // AI State (Local tracking of target only)
        currentAiTarget: null,
        aiModal: null,

        // TikTok Specific State
        tiktokConsent: false,
        tiktokCommercialToggle: false,
        tiktokBrandOrganic: false,
        tiktokBrandContent: false,
        tiktokPrivacyLevel: null, // No default value for compliance
        tiktokCaption: '', // New state for reactive preview
        tiktokPrivacyOptions: [],
        lastTiktokAccountId: null,

        // TikTok Interaction Disabling Logic
        tiktokCommentDisabled: false,
        tiktokDuetDisabled: false,
        tiktokStitchDisabled: false,

        // TikTok Interaction State (Manual selection required, no defaults)
        tiktokAllowComment: false,
        tiktokAllowDuet: false,
        tiktokAllowStitch: false,

        // TikTok Compliance State
        tiktokCreatorNickname: null,
        tiktokCanPost: true,
        tiktokPostBlockReason: null,
        tiktokMaxDuration: 60, // Default to 60s until fetched
        get isTiktokPhotoPost() {
            return this.selectedMedia.length > 0 && this.selectedMedia.every(m => m.type !== 'video');
        },
        get isTiktokPrivacyPrivate() {
            return this.tiktokPrivacyLevel === 'SELF_ONLY';
        },
        currentStep: 1,
        collapsedProviders: {},
        get filteredTiktokPrivacyOptions() {
            return this.tiktokPrivacyOptions.map(opt => {
                const disabled = opt.value === 'SELF_ONLY' && this.tiktokBrandContent;
                return {
                    ...opt,
                    disabled: disabled,
                    title: disabled ? 'Branded content visibility cannot be set to private.' : ''
                };
            });
        },
        get selectedTiktokAccount() {
            if (!window.socialAccounts) return null;
            const accountId = this.selectedAccounts.find(id => {
                const acc = window.socialAccounts.find(a => String(a.id) === String(id));
                return acc && acc.provider === 'tiktok';
            });
            if (!accountId) return null;
            return window.socialAccounts.find(a => String(a.id) === String(accountId));
        },

        init() {
            // Check for edit mode
            if (window.editMode && window.initialPostData) {
                const data = window.initialPostData;
                this.selectedAccounts = data.platform_accounts || [];
                this.general = data.general || { title: '', content: '', hashtags: '' };
                this.versions = data.versions || {};
                this.selectedMedia = data.selectedMedia || [];
                this.postImmediately = false; // Always false for edit
            } else {
                // Load Accounts from localStorage for NEW posts only
                const saved = localStorage.getItem('social_selected_accounts');
                if (saved) {
                    this.selectedAccounts = JSON.parse(saved);
                } else {
                    // Default to all accounts
                    if (window.socialAccounts) {
                        this.selectedAccounts = window.socialAccounts.map(a => String(a.id));
                    }
                }
            }

            // Load Pre-selected Media (from URL/Controller)
            if (window.preselectedMedia && window.preselectedMedia.length > 0) {
                this.selectedMedia = window.preselectedMedia;
            }

            // Watchers
            this.$watch('selectedAccounts', (value) => {
                localStorage.setItem('social_selected_accounts', JSON.stringify(value));
                this.updateActiveProviders(value);
                this.updateTikTokPrivacyOptions();
            });

            this.$watch('general', (val) => {
                if (!this.tiktokCaption || this.tiktokCaption === '') {
                    this.tiktokCaption = (val.content + ' ' + val.hashtags).trim();
                }
            }, { deep: true });

            // Watch tiktokCaption to sync back to general (Treat caption as title/content)
            this.$watch('tiktokCaption', (val) => {
                this.general.title = val;
                this.general.content = val;
            });

            // Watch commercial toggle to clear sub-options if turned off
            this.$watch('tiktokCommercialToggle', (val) => {
                if (!val) {
                    this.tiktokBrandOrganic = false;
                    this.tiktokBrandContent = false;
                }
            });

            // Watch privacy level to disable branded content if private
            this.$watch('tiktokPrivacyLevel', (val) => {
                if (val === 'SELF_ONLY' && this.tiktokBrandContent) {
                    this.tiktokBrandContent = false;
                    window.showToast('Branded content visibility cannot be set to private.', 'info');
                }
            });

            // Watch branded content to enforce privacy shift if needed
            this.$watch('tiktokBrandContent', (val) => {
                if (val && this.tiktokPrivacyLevel === 'SELF_ONLY') {
                    // This case is also handled by disabling the option in UI, 
                    // but if it somehow gets checked, we reset privacy.
                    this.tiktokPrivacyLevel = null;
                    window.showToast('Branded content requires Public or Friends visibility.', 'info');
                }
            });

            // Initial provider update
            this.updateActiveProviders(this.selectedAccounts);
            this.updateTikTokPrivacyOptions();

            // Initialize TikTok state explicitly to avoid mismatch
            this.tiktokPrivacyLevel = null;
            this.tiktokCaption = (this.general.content + ' ' + this.general.hashtags).trim();

            // Media Selection Listener
            window.addEventListener('media-selected', (event) => {
                const media = event.detail;
                if (this.pickerMode === 'youtube_thumbnail') {
                    if (media.type === 'video') {
                        window.showToast('Please select an image for thumbnail.', 'warning');
                        return;
                    }
                    this.youtubeThumbnail = media;
                    // Close modal if it's open (handled by bootstrap usually, but we can force it)
                    const modalEl = document.getElementById('mediaPickerModal');
                    const modal = window.bootstrap.Modal.getInstance(modalEl);
                    if (modal) modal.hide();
                } else if (this.pickerMode === 'tiktok_cover') {
                    if (media.type === 'video') {
                        window.showToast('Please select an image for cover.', 'warning');
                        return;
                    }
                    this.tiktokCover = media;
                    const modalEl = document.getElementById('mediaPickerModal');
                    const modal = window.bootstrap.Modal.getInstance(modalEl);
                    if (modal) modal.hide();
                } else {
                    // Logic for Main selection with TikTok active
                    if (this.activeProviders.includes('tiktok')) {
                        if (media.type === 'video') {
                            // If trying to add a video, check if there's already a video or images
                            const existingVideo = this.selectedMedia.find(m => m.type === 'video');
                            const hasImages = this.selectedMedia.some(m => m.type !== 'video');

                            if (hasImages) {
                                // Filter out the current media being selected from the check
                                const otherImages = this.selectedMedia.filter(m => m.type !== 'video' && m.id !== media.id);
                                if (otherImages.length > 0) {
                                    if (confirm('TikTok does not support mixing videos and photos. Remove current photos and add this video?')) {
                                        this.selectedMedia = [media];
                                    }
                                    return;
                                }
                            }

                            if (existingVideo && existingVideo.id !== media.id) {
                                if (confirm('TikTok only supports one video per post. Replace current video?')) {
                                    this.selectedMedia = this.selectedMedia.filter(m => m.type !== 'video');
                                    this.selectedMedia.push(media);
                                }
                                return;
                            }
                        } else {
                            // Adding an image
                            const hasVideo = this.selectedMedia.some(m => m.type === 'video');
                            if (hasVideo) {
                                window.showToast('TikTok does not support mixing videos and photos.', 'warning');
                                return;
                            }
                            if (this.selectedMedia.length >= 35) {
                                window.showToast('TikTok supports a maximum of 35 photos.', 'warning');
                                return;
                            }
                        }
                    }

                    // Standard avoid duplicates
                    if (!this.selectedMedia.find(m => m.id === media.id)) {
                        this.selectedMedia.push(media);
                    }
                }
            });

            // AI Selection Listener (From Store Modal)
            window.addEventListener('ai-suggestion-selected', (event) => {
                this.selectAiSuggestion(event.detail);
            });

            // Initialize AI Modal
            const aiModalEl = document.getElementById('aiSelectionModal');
            if (aiModalEl) {
                this.aiModal = new window.bootstrap.Modal(aiModalEl);
            }

            // Cleanup modal state on hide
            const mediaModalEl = document.getElementById('mediaPickerModal');
            if (mediaModalEl) {
                mediaModalEl.addEventListener('hidden.bs.modal', () => {
                    this.pickerMode = 'main';
                    window.mediaPickerTarget = 'main';
                });
            }
        },

        updateActiveProviders(selectedIds) {
            if (!window.socialAccounts) return;
            const providers = new Set();
            selectedIds.forEach(id => {
                const account = window.socialAccounts.find(a => String(a.id) === String(id));
                if (account) {
                    providers.add(account.provider);
                }
            });
            this.activeProviders = Array.from(providers);
            this.updateTikTokPrivacyOptions();
        },

        async updateTikTokPrivacyOptions() {
            if (!window.socialAccounts) {
                this.tiktokPrivacyOptions = [];
                return;
            }

            const tiktokAccount = window.socialAccounts.find(a => this.selectedAccounts.includes(String(a.id)) && a.provider === 'tiktok');

            if (!tiktokAccount) {
                this.tiktokPrivacyOptions = [];
                this.lastTiktokAccountId = null;
                return;
            }

            // If we already fetched for this account, skip
            if (this.lastTiktokAccountId === tiktokAccount.id) return;

            try {
                this.lastTiktokAccountId = tiktokAccount.id;
                const url = `${window.location.origin}/social-accounts/${tiktokAccount.id}/tiktok-info`;

                const response = await fetch(url);
                if (!response.ok) {
                    console.error(`TikTok: API Error ${response.status} fetching from ${url}`);
                    throw new Error('API Error');
                }
                const data = await response.json();

                // Update Compliance State
                this.tiktokCreatorNickname = data.creator_nickname || null;
                this.tiktokCanPost = data.can_post !== false; // Default true if missing
                this.tiktokPostBlockReason = data.can_post === false ? (data.error_message || 'Posting capability is currently disabled for this account.') : null;
                this.tiktokMaxDuration = data.max_video_post_duration_sec || 60;

                if (!this.tiktokCanPost) {
                    window.showToast(this.tiktokPostBlockReason, 'error');
                }

                if (data.privacy_level_options) {
                    const map = {
                        'PUBLIC_TO_EVERYONE': 'Everyone',
                        'MUTUAL_FOLLOW_FRIENDS': 'Friends',
                        'SELF_ONLY': 'Only you'
                    };

                    this.tiktokPrivacyOptions = data.privacy_level_options.map(opt => ({
                        value: opt,
                        label: map[opt] || opt.replace(/_/g, ' ').toLowerCase().replace(/\b\w/g, l => l.toUpperCase())
                    }));

                    // Mandatory: No default value for compliance.
                    this.tiktokPrivacyLevel = null;

                    // Update interaction disabled states
                    this.tiktokCommentDisabled = data.comment_disabled || false;
                    this.tiktokDuetDisabled = data.duet_disabled || false;
                    this.tiktokStitchDisabled = data.stitch_disabled || false;
                }
            } catch (e) {
                console.error('Failed to fetch TikTok privacy options', e);
                this.tiktokPrivacyOptions = [
                    { value: 'PUBLIC_TO_EVERYONE', label: 'Everyone' },
                    { value: 'MUTUAL_FOLLOW_FRIENDS', label: 'Friends' },
                    { value: 'SELF_ONLY', label: 'Only you' }
                ];
                this.tiktokPrivacyLevel = null;
            }
        },

        isSelected(id) {
            return this.selectedAccounts.includes(String(id));
        },

        handlePlatformChange(provider, id) {
            // Logic managed by x-model
        },

        removeMedia(id) {
            this.selectedMedia = this.selectedMedia.filter(m => m.id !== id);
            if (this.youtubeThumbnail && this.youtubeThumbnail.id === id) {
                this.youtubeThumbnail = null;
            }
        },

        openMediaPicker(mode = 'main') {
            this.pickerMode = mode;
            window.mediaPickerTarget = mode;
            const modal = new window.bootstrap.Modal(document.getElementById('mediaPickerModal'));
            modal.show();
        },

        // AI Logic
        openAiModal(targetType, platform = null) {

            this.currentAiTarget = { type: targetType, platform: platform };

            // Gather Context
            // Gather Context
            let context = '';

            // Priority:
            // 1. If target is 'title', try to get context from description/content. If empty, prompt.
            // 2. If target is 'description', try to get context from title. If empty, prompt.

            // Current Content State
            const currentTitle = this.general.title ? this.general.title.trim() : '';
            const currentContent = this.general.content ? this.general.content.trim() : '';

            if (targetType === 'title' || targetType === 'youtube_title') {
                // If generating a title, base it on the content if available
                if (currentContent) context = currentContent;
                else if (currentTitle) context = currentTitle; // Use draft title as context
            }
            else {
                // For other types (description, hooks, hashtags), use Title + Content
                // Use Title as primary context hook if available
                if (currentTitle) context = currentTitle;
                if (currentContent) context += (context ? ' ' : '') + currentContent;
            }

            if (!context.trim()) {
                context = prompt("What is your post about?");
                if (!context) return;
            }



            // Reset Store State

            window.Alpine.store('ai').setLoading(true);

            if (this.aiModal) this.aiModal.show();

            // Fetch Suggestions

            fetch('/ai/suggest', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    type: targetType,
                    context: context,
                    platform: platform,
                    tone: this.general.tone,
                })
            })
                .then(res => {

                    if (res.status === 419) {
                        window.showToast('Session expired. Please refresh the page.', 'error');
                        location.reload();
                        return;
                    }
                    return res.json();
                })
                .then(data => {


                    if (data && data.suggestions && data.suggestions.length > 0) {

                        window.Alpine.store('ai').setSuggestions(data.suggestions);
                    } else {

                        window.Alpine.store('ai').setError();
                        window.showToast('Could not generate suggestions.', 'error');
                        if (this.aiModal) this.aiModal.hide();
                    }
                })
                .catch(err => {
                    console.error('[PostForm] AI Error:', err);
                    window.Alpine.store('ai').setError();
                    window.showToast('Failed to get AI suggestions.', 'error');
                    if (this.aiModal) this.aiModal.hide();
                });
        },

        suggestMore() {
            if (this.currentAiTarget) {
                this.openAiModal(this.currentAiTarget.type, this.currentAiTarget.platform);
            }
        },

        // Smart Schedule Logic
        getSmartSchedule() {
            const accounts = this.selectedAccounts;
            if (accounts.length === 0) {
                window.showToast('Please select at least one account first.', 'warning');
                return;
            }

            // Show loading state (reuse simple alert or proper UI if possible, for now simple button state)
            const btn = document.getElementById('smartScheduleBtn');
            const originalText = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Calculating...';
            }

            fetch('/posts/smart-schedule', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({ accounts: accounts })
            })
                .then(res => res.json())
                .then(data => {
                    if (data.time) {
                        // Convert ISO time to local datetime-local format: YYYY-MM-DDTHH:MM
                        const date = new Date(data.time);

                        // Format to local string manually to match input type="datetime-local" requirement (YYYY-MM-DDTHH:MM)
                        // Note: data.time is ISO (UTC usually or offset). We want to set the input which expects Local Time.
                        // The Service returns an ISO string. new Date(iso) parses it correctly.
                        // We need to format it as "YYYY-MM-DDTHH:mm" in LOCAL time.

                        const year = date.getFullYear();
                        const month = String(date.getMonth() + 1).padStart(2, '0');
                        const day = String(date.getDate()).padStart(2, '0');
                        const hours = String(date.getHours()).padStart(2, '0');
                        const minutes = String(date.getMinutes()).padStart(2, '0');

                        const localIso = `${year}-${month}-${day}T${hours}:${minutes}`;

                        document.querySelector('input[name="scheduled_at"]').value = localIso;

                        // Uncheck "Publish Now" if checked
                        this.postImmediately = false;

                        // Helper text
                        const helper = document.getElementById('smartScheduleHelper');
                        if (helper) {
                            helper.innerHTML = `<i class="bi bi-lightbulb-fill text-warning"></i> ${data.reason}`;
                            helper.classList.remove('d-none');
                        }
                    }
                })
                .catch(err => {
                    console.error(err);
                    window.showToast('Failed to get smart schedule.', 'error');
                })
                .finally(() => {
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = originalText;
                    }
                });
        },

        selectAiSuggestion(text) {
            if (!this.currentAiTarget) return;

            const { type, platform } = this.currentAiTarget;

            if (typeof text === 'object') {
                // Handle Bundle
                if (type === 'full_post') {
                    if (text.title) this.general.title = text.title;
                    if (text.content) this.general.content = text.content;
                    if (text.hashtags) this.general.hashtags = text.hashtags;
                } else if (type === 'title') {
                    this.general.title = text.title || text.content;
                } else {
                    this.general.content = text.content;
                    if (text.hashtags) this.general.hashtags = text.hashtags;
                }
            } else {
                // Handle String
                if (type === 'title') {
                    this.general.title = text;
                } else if (type === 'description') {
                    this.general.content = text;
                } else if (type === 'video_hook' && !platform) {
                    // Generic hook -> maps to General Content
                    this.general.content = text;
                } else if (type === 'hashtags') {
                    // Extra cleanup just in case
                    this.general.hashtags = text.replace(/[\[\]"]/g, '').trim();
                } else {
                    // Platform specific fields
                    let selector = '';
                    if (type === 'youtube_title') selector = `input[name="versions[youtube][title]"]`;
                    else if (type === 'youtube_description') selector = `textarea[name="versions[youtube][description]"]`;

                    else if (type === 'tiktok_caption') selector = `textarea[name="versions[tiktok][content]"]`;
                    else if (type === 'video_hook') {
                        if (platform === 'youtube') selector = `textarea[name="versions[youtube][description]"]`;
                        else if (platform === 'tiktok') {
                            selector = `textarea[name="versions[tiktok][content]"]`;
                            // Also update the alpine state for reactive preview
                            this.tiktokCaption = text;
                        }
                        else selector = `textarea[name="versions[${platform}][content]"]`;
                    }
                    else if (type.endsWith('_content')) {
                        selector = `textarea[name="versions[${platform}][content]"]`;
                        if (platform === 'tiktok') this.tiktokCaption = text;
                    }

                    if (selector) {
                        const el = document.querySelector(selector);
                        if (el) {
                            el.value = text;
                            // Dispatch input event to ensure any listeners run
                            el.dispatchEvent(new Event('input'));
                        }
                    }
                }
            }

            if (this.aiModal) this.aiModal.hide();
        },

        submitForm() {
            if (this.isSubmitting) return;

            // 1. Check Accounts
            if (this.selectedAccounts.length === 0) {
                window.showToast('Please select at least one social account to publish to.', 'warning');
                return;
            }

            // 2. Platform Specific Validation
            const providers = this.activeProviders;
            let errors = [];

            // TikTok Specific Validation (UX Compliance)
            if (providers.includes('tiktok')) {
                // Check explicit consent (UX Guideline #4)
                if (!this.tiktokConsent) {
                    errors.push('TikTok: You must confirm that your content complies with TikTok\'s Community Guidelines.');
                }

                // Privacy Selection (Requirement #b)
                if (!this.tiktokPrivacyLevel) {
                    errors.push('TikTok: Please manually select who can watch this video.');
                }

                // Check commercial disclosure completeness
                if (this.tiktokCommercialToggle && !this.tiktokBrandOrganic && !this.tiktokBrandContent) {
                    errors.push('TikTok: If Content Disclosure Setting is enabled, you must select "Your Brand" or "Branded Content".');
                }

                // Check media selection
                if (this.selectedMedia.length === 0) {
                    errors.push('TikTok requires at least one video to be selected.');
                } else if (this.selectedMedia[0].type === 'video') {
                    // Check duration compliance
                    // Note: duration is in seconds. Comparison should depend on precise availability
                    const duration = this.selectedMedia[0].duration;
                    if (duration && duration > this.tiktokMaxDuration) {
                        errors.push(`TikTok: Video duration (${duration}s) exceeds the limit of ${this.tiktokMaxDuration}s for this account.`);
                    }
                }

                // Check Rate Limit Block
                if (!this.tiktokCanPost) {
                    errors.push(this.tiktokPostBlockReason || 'Posting to TikTok is currently disabled for this account.');
                }
            }

            // Helper to get value from input or general fallback
            const getValue = (provider, field) => {
                const specificInput = document.querySelector(`[name="versions[${provider}][${field}]"]`);
                const specificVal = specificInput ? specificInput.value.trim() : '';
                return specificVal || (field === 'title' ? this.general.title : (field === 'content' || field === 'description' ? this.general.content : ''));
            };

            if (providers.includes('youtube')) {
                const title = getValue('youtube', 'title');
                if (!title) {
                    errors.push('YouTube requires a Video Title.');
                }
            }

            // 3. General Content Validation
            providers.forEach(p => {
                if (p === 'youtube') return;
                const content = getValue(p, 'content');
                const hasMedia = this.selectedMedia.length > 0;
                if (!content && !hasMedia) {
                    errors.push(`${p.charAt(0).toUpperCase() + p.slice(1)} requires content (text or media).`);
                }
            });

            if (errors.length > 0) {
                const uniqueErrors = [...new Set(errors)];
                this.validationError = 'Unable to publish:\n• ' + uniqueErrors.join('\n• ');
                this.activeTab = providers.includes('tiktok') ? 'tiktok' : this.activeTab;
                window.scrollTo({ top: 0, behavior: 'smooth' });
                return;
            }

            // Validation Passed
            this.validationError = null;
            this.isSubmitting = true;

            // Point 5d: TikTok UX Compliance - Immediate notification about processing time
            if (providers.includes('tiktok')) {
                if (window.showToast) {
                    window.showToast(
                        'Uploading to TikTok... Your content may take a few minutes to process and appear on your profile.',
                        'info',
                        5000
                    );
                }
            }

            document.getElementById('postForm').submit();
        },

        // Computed Properties
        get submitButtonText() {
            if (this.isSubmitting) return 'Publishing...';
            if (this.activeProviders.length === 1 && this.activeProviders[0] === 'tiktok') {
                return 'Post to TikTok';
            }
            return 'Publish';
        },

        get submitButtonTooltip() {
            if (this.activeProviders.includes('tiktok')) {
                if (!this.tiktokConsent) {
                    return 'You must confirm compliance with Community Guidelines to publish to TikTok.';
                }
                if (this.tiktokCommercialToggle && !this.tiktokBrandOrganic && !this.tiktokBrandContent) {
                    return 'You need to indicate if your content promotes yourself, a third party, or both.';
                }
                if (!this.tiktokPrivacyLevel) {
                    return 'Please select who can watch this video.';
                }
            }
            return '';
        },

        get isPublishDisabled() {
            if (this.isSubmitting) return true;

            if (this.activeProviders.includes('tiktok')) {
                // Must have express consent (Requirement 5c)
                if (!this.tiktokConsent) {
                    return true;
                }

                // Disable if commercial toggle is on but no sub-option selected
                if (this.tiktokCommercialToggle && !this.tiktokBrandOrganic && !this.tiktokBrandContent) {
                    return true;
                }

                // Requirement: Manual selection of privacy status, no default.
                if (!this.tiktokPrivacyLevel) {
                    return true;
                }
            }
            return false;
        },

        // Helper Formatters
        formatSize(bytes) {
            if (!bytes) return '';
            const mb = bytes / (1024 * 1024);
            return mb.toFixed(1) + ' MB';
        },

        formatDuration(seconds) {
            if (!seconds) return '';
            const mins = Math.floor(seconds / 60);
            const secs = Math.floor(seconds % 60);
            return `${mins.toString().padStart(2, '0')}:${secs.toString().padStart(2, '0')}`;
        }
    }
}

// Make it available globally
window.postForm = postForm;
