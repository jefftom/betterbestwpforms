/**
 * WP BetterForms Frontend JavaScript
 * Lightweight, optimized for performance (<15KB minified)
 */

(function(window, document, wpbf) {
    'use strict';

    // Early exit if wpbf not defined
    if (!wpbf) return;

    // Cache DOM queries
    const cache = new WeakMap();
    
    // Debounce utility
    const debounce = (func, wait) => {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    };

    // Main Form Handler Class
    class BetterForm {
        constructor(form) {
            this.form = form;
            this.formId = form.dataset.formId;
            this.submitBtn = form.querySelector('.wpbf-submit');
            this.isSubmitting = false;
            this.validators = {};
            
            this.init();
        }

        init() {
            // Lazy load conditional logic only if needed
            if (this.form.querySelector('[data-conditional]')) {
                this.initConditionalLogic();
            }

            // Event listeners
            this.form.addEventListener('submit', this.handleSubmit.bind(this));
            
            // Real-time validation (debounced)
            this.form.querySelectorAll('input, textarea, select').forEach(field => {
                field.addEventListener('blur', this.validateField.bind(this, field));
                field.addEventListener('input', debounce(this.validateField.bind(this, field), 500));
            });

            // File upload handler
            this.form.querySelectorAll('input[type="file"]').forEach(input => {
                input.addEventListener('change', this.handleFileSelect.bind(this));
            });

            // Initialize progress indicator for multi-step forms
            if (this.form.classList.contains('wpbf-multi-step')) {
                this.initMultiStep();
            }
        }

        handleSubmit(e) {
            e.preventDefault();
            
            if (this.isSubmitting) return;
            
            // Validate all fields
            if (!this.validateForm()) {
                this.showError(wpbf.strings.validation_failed);
                return;
            }

            this.isSubmitting = true;
            this.setLoadingState(true);

            // Collect form data
            const formData = new FormData(this.form);
            formData.append('action', 'wpbf_submit_form');
            formData.append('nonce', wpbf.nonce);
            formData.append('form_id', this.formId);

            // AJAX submission
            if (wpbf.settings.ajax_submit) {
                this.submitAjax(formData);
            } else {
                this.form.submit();
            }
        }

        submitAjax(formData) {
            fetch(wpbf.ajax_url, {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    this.handleSuccess(data.data);
                } else {
                    this.handleError(data.data);
                }
            })
            .catch(error => {
                this.handleError({ message: wpbf.strings.error });
                console.error('Form submission error:', error);
            })
            .finally(() => {
                this.isSubmitting = false;
                this.setLoadingState(false);
            });
        }

        handleSuccess(data) {
            // Track conversion
            if (window.gtag) {
                gtag('event', 'form_submit', {
                    form_id: this.formId,
                    form_name: this.form.dataset.formName
                });
            }

            // Handle confirmation
            if (data.confirmation_type === 'message') {
                this.showConfirmation(data.confirmation_message);
            } else if (data.confirmation_type === 'redirect') {
                window.location.href = data.redirect_url;
            } else if (data.confirmation_type === 'page') {
                this.loadPage(data.page_id);
            }

            // Reset form if needed
            if (data.reset_form) {
                this.form.reset();
            }

            // Trigger custom event
            this.form.dispatchEvent(new CustomEvent('wpbf:success', { detail: data }));
        }

        handleError(data) {
            const message = data.message || wpbf.strings.error;
            this.showError(message);

            // Show field-specific errors
            if (data.field_errors) {
                Object.keys(data.field_errors).forEach(fieldName => {
                    const field = this.form.querySelector(`[name="${fieldName}"]`);
                    if (field) {
                        this.showFieldError(field, data.field_errors[fieldName]);
                    }
                });
            }

            // Trigger custom event
            this.form.dispatchEvent(new CustomEvent('wpbf:error', { detail: data }));
        }

        validateForm() {
            let isValid = true;
            const fields = this.form.querySelectorAll('[required], [data-validate]');
            
            fields.forEach(field => {
                if (!this.validateField(field)) {
                    isValid = false;
                }
            });

            return isValid;
        }

        validateField(field) {
            // Skip hidden fields
            if (field.offsetParent === null) return true;

            const value = field.value.trim();
            const type = field.type || field.tagName.toLowerCase();
            let isValid = true;
            let errorMessage = '';

            // Required validation
            if (field.hasAttribute('required') && !value) {
                isValid = false;
                errorMessage = wpbf.strings.required;
            }
            
            // Email validation
            else if (type === 'email' && value) {
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailRegex.test(value)) {
                    isValid = false;
                    errorMessage = wpbf.strings.invalid_email;
                }
            }
            
            // Pattern validation
            else if (field.hasAttribute('pattern') && value) {
                const pattern = new RegExp(field.getAttribute('pattern'));
                if (!pattern.test(value)) {
                    isValid = false;
                    errorMessage = field.dataset.errorMessage || wpbf.strings.invalid_format;
                }
            }

            // Custom validators
            const validator = field.dataset.validate;
            if (validator && this.validators[validator]) {
                const result = this.validators[validator](value, field);
                if (result !== true) {
                    isValid = false;
                    errorMessage = result;
                }
            }

            // Update UI
            if (isValid) {
                this.clearFieldError(field);
            } else {
                this.showFieldError(field, errorMessage);
            }

            return isValid;
        }

        showFieldError(field, message) {
            field.classList.add('wpbf-error');
            
            let errorEl = field.parentElement.querySelector('.wpbf-field-error');
            if (!errorEl) {
                errorEl = document.createElement('span');
                errorEl.className = 'wpbf-field-error';
                field.parentElement.appendChild(errorEl);
            }
            errorEl.textContent = message;
        }

        clearFieldError(field) {
            field.classList.remove('wpbf-error');
            const errorEl = field.parentElement.querySelector('.wpbf-field-error');
            if (errorEl) {
                errorEl.remove();
            }
        }

        showConfirmation(message) {
            const confirmationEl = document.createElement('div');
            confirmationEl.className = 'wpbf-confirmation';
            confirmationEl.innerHTML = message;
            
            this.form.style.display = 'none';
            this.form.parentElement.insertBefore(confirmationEl, this.form);
        }

        showError(message) {
            let errorEl = this.form.querySelector('.wpbf-form-error');
            if (!errorEl) {
                errorEl = document.createElement('div');
                errorEl.className = 'wpbf-form-error';
                this.form.insertBefore(errorEl, this.form.firstChild);
            }
            errorEl.innerHTML = message;
            errorEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }

        setLoadingState(loading) {
            if (loading) {
                this.submitBtn.disabled = true;
                this.submitBtn.dataset.originalText = this.submitBtn.textContent;
                this.submitBtn.textContent = wpbf.strings.submitting;
                this.form.classList.add('wpbf-loading');
            } else {
                this.submitBtn.disabled = false;
                this.submitBtn.textContent = this.submitBtn.dataset.originalText || wpbf.strings.submit;
                this.form.classList.remove('wpbf-loading');
            }
        }

        // Conditional Logic Handler
        initConditionalLogic() {
            const conditionalFields = this.form.querySelectorAll('[data-conditional]');
            
            conditionalFields.forEach(field => {
                const rules = JSON.parse(field.dataset.conditional);
                this.setupConditionalField(field, rules);
            });
        }

        setupConditionalField(field, rules) {
            const checkConditions = () => {
                let shouldShow = rules.logic === 'all';
                
                rules.conditions.forEach(condition => {
                    const sourceField = this.form.querySelector(`[name="${condition.field}"]`);
                    if (!sourceField) return;
                    
                    const sourceValue = sourceField.type === 'checkbox' 
                        ? sourceField.checked 
                        : sourceField.value;
                    
                    let matches = false;
                    
                    switch (condition.operator) {
                        case 'equals':
                            matches = sourceValue == condition.value;
                            break;
                        case 'not_equals':
                            matches = sourceValue != condition.value;
                            break;
                        case 'contains':
                            matches = sourceValue.includes(condition.value);
                            break;
                        case 'greater_than':
                            matches = parseFloat(sourceValue) > parseFloat(condition.value);
                            break;
                        case 'less_than':
                            matches = parseFloat(sourceValue) < parseFloat(condition.value);
                            break;
                        case 'empty':
                            matches = !sourceValue;
                            break;
                        case 'not_empty':
                            matches = !!sourceValue;
                            break;
                    }
                    
                    if (rules.logic === 'all') {
                        shouldShow = shouldShow && matches;
                    } else {
                        shouldShow = shouldShow || matches;
                    }
                });
                
                // Show/hide field
                const container = field.closest('.wpbf-field-wrap');
                if (shouldShow) {
                    container.style.display = '';
                    container.querySelectorAll('input, select, textarea').forEach(input => {
                        input.disabled = false;
                    });
                } else {
                    container.style.display = 'none';
                    container.querySelectorAll('input, select, textarea').forEach(input => {
                        input.disabled = true;
                    });
                }
            };
            
            // Initial check
            checkConditions();
            
            // Listen for changes
            rules.conditions.forEach(condition => {
                const sourceField = this.form.querySelector(`[name="${condition.field}"]`);
                if (sourceField) {
                    sourceField.addEventListener('change', checkConditions);
                    sourceField.addEventListener('input', debounce(checkConditions, 100));
                }
            });
        }

        // Multi-step form handler
        initMultiStep() {
            this.currentStep = 1;
            this.steps = this.form.querySelectorAll('.wpbf-step');
            this.totalSteps = this.steps.length;
            
            // Create progress bar
            this.createProgressBar();
            
            // Show first step
            this.showStep(1);
            
            // Navigation buttons
            this.form.querySelectorAll('.wpbf-next-step').forEach(btn => {
                btn.addEventListener('click', e => {
                    e.preventDefault();
                    if (this.validateStep(this.currentStep)) {
                        this.nextStep();
                    }
                });
            });
            
            this.form.querySelectorAll('.wpbf-prev-step').forEach(btn => {
                btn.addEventListener('click', e => {
                    e.preventDefault();
                    this.prevStep();
                });
            });
        }

        createProgressBar() {
            const progressBar = document.createElement('div');
            progressBar.className = 'wpbf-progress-bar';
            
            const progress = document.createElement('div');
            progress.className = 'wpbf-progress';
            progress.style.width = '0%';
            
            const stepIndicators = document.createElement('div');
            stepIndicators.className = 'wpbf-step-indicators';
            
            for (let i = 1; i <= this.totalSteps; i++) {
                const indicator = document.createElement('span');
                indicator.className = 'wpbf-step-indicator';
                indicator.textContent = i;
                indicator.addEventListener('click', () => {
                    if (i < this.currentStep || this.validateStep(this.currentStep)) {
                        this.showStep(i);
                    }
                });
                stepIndicators.appendChild(indicator);
            }
            
            progressBar.appendChild(progress);
            progressBar.appendChild(stepIndicators);
            this.form.insertBefore(progressBar, this.form.firstChild);
            
            this.progressBar = progress;
            this.stepIndicators = stepIndicators.querySelectorAll('.wpbf-step-indicator');
        }

        showStep(stepNumber) {
            this.steps.forEach((step, index) => {
                step.style.display = index + 1 === stepNumber ? 'block' : 'none';
            });
            
            this.currentStep = stepNumber;
            this.updateProgress();
        }

        nextStep() {
            if (this.currentStep < this.totalSteps) {
                this.showStep(this.currentStep + 1);
            }
        }

        prevStep() {
            if (this.currentStep > 1) {
                this.showStep(this.currentStep - 1);
            }
        }

        validateStep(stepNumber) {
            const step = this.steps[stepNumber - 1];
            const fields = step.querySelectorAll('[required], [data-validate]');
            let isValid = true;
            
            fields.forEach(field => {
                if (!this.validateField(field)) {
                    isValid = false;
                }
            });
            
            return isValid;
        }

        updateProgress() {
            const percentage = ((this.currentStep - 1) / (this.totalSteps - 1)) * 100;
            this.progressBar.style.width = percentage + '%';
            
            this.stepIndicators.forEach((indicator, index) => {
                indicator.classList.toggle('active', index < this.currentStep);
                indicator.classList.toggle('current', index + 1 === this.currentStep);
            });
        }

        // File upload handler
        handleFileSelect(e) {
            const input = e.target;
            const files = input.files;
            
            if (!files.length) return;
            
            const maxSize = parseInt(input.dataset.maxSize || 5242880); // 5MB default
            const allowedTypes = input.accept ? input.accept.split(',') : [];
            
            for (let file of files) {
                // Size validation
                if (file.size > maxSize) {
                    this.showFieldError(input, `File size must be less than ${this.formatFileSize(maxSize)}`);
                    input.value = '';
                    return;
                }
                
                // Type validation
                if (allowedTypes.length && !this.isAllowedType(file, allowedTypes)) {
                    this.showFieldError(input, 'File type not allowed');
                    input.value = '';
                    return;
                }
            }
            
            // Show preview if image
            if (input.dataset.preview && files[0].type.startsWith('image/')) {
                this.showImagePreview(input, files[0]);
            }
        }

        formatFileSize(bytes) {
            const sizes = ['Bytes', 'KB', 'MB', 'GB'];
            if (bytes === 0) return '0 Bytes';
            const i = Math.floor(Math.log(bytes) / Math.log(1024));
            return Math.round(bytes / Math.pow(1024, i) * 100) / 100 + ' ' + sizes[i];
        }

        isAllowedType(file, allowedTypes) {
            return allowedTypes.some(type => {
                type = type.trim();
                if (type.startsWith('.')) {
                    return file.name.toLowerCase().endsWith(type.toLowerCase());
                }
                return file.type === type || file.type.startsWith(type.replace('*', ''));
            });
        }

        showImagePreview(input, file) {
            const reader = new FileReader();
            reader.onload = e => {
                let preview = input.parentElement.querySelector('.wpbf-file-preview');
                if (!preview) {
                    preview = document.createElement('div');
                    preview.className = 'wpbf-file-preview';
                    input.parentElement.appendChild(preview);
                }
                preview.innerHTML = `<img src="${e.target.result}" alt="Preview">`;
            };
            reader.readAsDataURL(file);
        }

        // Add custom validator
        addValidator(name, callback) {
            this.validators[name] = callback;
        }
    }

    // Initialize forms when DOM is ready
    const init = () => {
        const forms = document.querySelectorAll('.wpbf-form');
        forms.forEach(form => {
            if (!cache.has(form)) {
                const instance = new BetterForm(form);
                cache.set(form, instance);
            }
        });
    };

    // Initialize on various events
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    // Reinitialize after AJAX loads (for page builders)
    document.addEventListener('wpbf:init', init);

    // Expose API
    window.WPBetterForms = {
        init,
        getInstance: (form) => cache.get(form),
        addValidator: (name, callback) => {
            BetterForm.prototype.validators[name] = callback;
        }
    };

})(window, document, window.wpbf_frontend);
