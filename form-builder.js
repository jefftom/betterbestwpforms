/**
 * WP BetterForms - Form Builder
 * Modern React-based drag-and-drop form builder
 */

const { useState, useEffect, useRef, useCallback } = wp.element;
const { Button, Panel, PanelBody, PanelRow, TextControl, SelectControl, ToggleControl, TabPanel, Notice, Spinner } = wp.components;
const { __ } = wp.i18n;
const apiFetch = wp.apiFetch;

// Field types configuration
const FIELD_TYPES = {
    basic: {
        label: __('Basic Fields', 'wp-betterforms'),
        fields: [
            { type: 'text', label: __('Single Line Text', 'wp-betterforms'), icon: '📝' },
            { type: 'textarea', label: __('Paragraph Text', 'wp-betterforms'), icon: '📄' },
            { type: 'email', label: __('Email', 'wp-betterforms'), icon: '✉️' },
            { type: 'number', label: __('Number', 'wp-betterforms'), icon: '🔢' },
            { type: 'phone', label: __('Phone', 'wp-betterforms'), icon: '📱' },
            { type: 'select', label: __('Dropdown', 'wp-betterforms'), icon: '▼' },
            { type: 'checkbox', label: __('Checkboxes', 'wp-betterforms'), icon: '☑️' },
            { type: 'radio', label: __('Radio Buttons', 'wp-betterforms'), icon: '⭕' },
        ]
    },
    advanced: {
        label: __('Advanced Fields', 'wp-betterforms'),
        fields: [
            { type: 'date', label: __('Date', 'wp-betterforms'), icon: '📅' },
            { type: 'time', label: __('Time', 'wp-betterforms'), icon: '⏰' },
            { type: 'file', label: __('File Upload', 'wp-betterforms'), icon: '📎' },
            { type: 'url', label: __('Website/URL', 'wp-betterforms'), icon: '🔗' },
            { type: 'password', label: __('Password', 'wp-betterforms'), icon: '🔒' },
            { type: 'hidden', label: __('Hidden Field', 'wp-betterforms'), icon: '👁️' },
            { type: 'html', label: __('HTML/Content', 'wp-betterforms'), icon: '🌐' },
            { type: 'divider', label: __('Section Divider', 'wp-betterforms'), icon: '➖' },
        ]
    },
    fancy: {
        label: __('Fancy Fields', 'wp-betterforms'),
        fields: [
            { type: 'rating', label: __('Star Rating', 'wp-betterforms'), icon: '⭐' },
            { type: 'slider', label: __('Slider', 'wp-betterforms'), icon: '🎚️' },
            { type: 'color', label: __('Color Picker', 'wp-betterforms'), icon: '🎨' },
            { type: 'signature', label: __('Signature', 'wp-betterforms'), icon: '✍️' },
            { type: 'repeater', label: __('Repeater', 'wp-betterforms'), icon: '🔁' },
            { type: 'likert', label: __('Likert Scale', 'wp-betterforms'), icon: '📊' },
            { type: 'nps', label: __('NPS Score', 'wp-betterforms'), icon: '💯' },
            { type: 'calculation', label: __('Calculation', 'wp-betterforms'), icon: '🧮' },
        ]
    },
    payment: {
        label: __('Payment Fields', 'wp-betterforms'),
        fields: [
            { type: 'payment_single', label: __('Single Item', 'wp-betterforms'), icon: '💰' },
            { type: 'payment_multiple', label: __('Multiple Items', 'wp-betterforms'), icon: '🛒' },
            { type: 'payment_subscription', label: __('Subscription', 'wp-betterforms'), icon: '🔄' },
            { type: 'payment_total', label: __('Total', 'wp-betterforms'), icon: '💳' },
        ]
    }
};

// Main Form Builder Component
const FormBuilder = () => {
    const [formData, setFormData] = useState({
        title: '',
        description: '',
        fields: [],
        settings: {
            ajax: true,
            honeypot: true,
            recaptcha: false,
            save_ip: true,
            save_user_agent: true,
        },
        notifications: [],
        confirmations: [{
            type: 'message',
            message: __('Thank you for your submission!', 'wp-betterforms')
        }]
    });
    
    const [selectedField, setSelectedField] = useState(null);
    const [isSaving, setIsSaving] = useState(false);
    const [saveMessage, setSaveMessage] = useState('');
    const [isDragging, setIsDragging] = useState(false);
    const dragItem = useRef(null);
    const dragOverItem = useRef(null);

    // Load form data if editing
    useEffect(() => {
        const urlParams = new URLSearchParams(window.location.search);
        const formId = urlParams.get('form_id');
        
        if (formId) {
            loadForm(formId);
        }
    }, []);

    const loadForm = async (formId) => {
        try {
            const response = await apiFetch({
                path: `/wpbf/v1/forms/${formId}`,
            });
            setFormData(response);
        } catch (error) {
            console.error('Error loading form:', error);
        }
    };

    const saveForm = async () => {
        setIsSaving(true);
        setSaveMessage('');
        
        try {
            const urlParams = new URLSearchParams(window.location.search);
            const formId = urlParams.get('form_id');
            
            const method = formId ? 'PUT' : 'POST';
            const path = formId ? `/wpbf/v1/forms/${formId}` : '/wpbf/v1/forms';
            
            const response = await apiFetch({
                path: path,
                method: method,
                data: formData
            });
            
            setSaveMessage(__('Form saved successfully!', 'wp-betterforms'));
            
            if (!formId && response.id) {
                // Redirect to edit page after creating new form
                window.location.href = `admin.php?page=wpbf-edit&form_id=${response.id}`;
            }
        } catch (error) {
            setSaveMessage(__('Error saving form. Please try again.', 'wp-betterforms'));
            console.error('Save error:', error);
        } finally {
            setIsSaving(false);
        }
    };

    const addField = (fieldType) => {
        const newField = {
            id: Date.now(),
            type: fieldType.type,
            label: fieldType.label,
            name: `field_${Date.now()}`,
            required: false,
            placeholder: '',
            description: '',
            validation: {},
            conditional_logic: null,
            options: fieldType.type === 'select' || fieldType.type === 'checkbox' || fieldType.type === 'radio' 
                ? [{ label: 'Option 1', value: 'option1' }] 
                : null
        };
        
        setFormData({
            ...formData,
            fields: [...formData.fields, newField]
        });
        
        setSelectedField(newField.id);
    };

    const updateField = (fieldId, updates) => {
        setFormData({
            ...formData,
            fields: formData.fields.map(field => 
                field.id === fieldId ? { ...field, ...updates } : field
            )
        });
    };

    const deleteField = (fieldId) => {
        setFormData({
            ...formData,
            fields: formData.fields.filter(field => field.id !== fieldId)
        });
        setSelectedField(null);
    };

    const handleDragStart = (e, index) => {
        dragItem.current = index;
        setIsDragging(true);
    };

    const handleDragEnter = (e, index) => {
        dragOverItem.current = index;
    };

    const handleDragEnd = () => {
        if (dragItem.current !== null && dragOverItem.current !== null) {
            const draggedField = formData.fields[dragItem.current];
            const newFields = [...formData.fields];
            
            // Remove dragged item
            newFields.splice(dragItem.current, 1);
            
            // Insert at new position
            newFields.splice(dragOverItem.current, 0, draggedField);
            
            setFormData({
                ...formData,
                fields: newFields
            });
        }
        
        dragItem.current = null;
        dragOverItem.current = null;
        setIsDragging(false);
    };

    return (
        <div className="wpbf-form-builder">
            <div className="wpbf-builder-header">
                <h1>{__('Form Builder', 'wp-betterforms')}</h1>
                <div className="wpbf-builder-actions">
                    <Button isSecondary onClick={() => window.location.href = 'admin.php?page=wpbf'}>
                        {__('Cancel', 'wp-betterforms')}
                    </Button>
                    <Button isPrimary onClick={saveForm} disabled={isSaving}>
                        {isSaving ? <Spinner /> : __('Save Form', 'wp-betterforms')}
                    </Button>
                </div>
            </div>

            {saveMessage && (
                <Notice status={saveMessage.includes('Error') ? 'error' : 'success'} isDismissible>
                    {saveMessage}
                </Notice>
            )}

            <div className="wpbf-builder-main">
                <div className="wpbf-builder-sidebar">
                    <TabPanel
                        className="wpbf-tabs"
                        activeClass="active-tab"
                        tabs={[
                            {
                                name: 'fields',
                                title: __('Fields', 'wp-betterforms'),
                                className: 'tab-fields',
                            },
                            {
                                name: 'settings',
                                title: __('Settings', 'wp-betterforms'),
                                className: 'tab-settings',
                            },
                        ]}
                    >
                        {(tab) => {
                            if (tab.name === 'fields') {
                                return (
                                    <div className="wpbf-field-types">
                                        {Object.keys(FIELD_TYPES).map(category => (
                                            <PanelBody 
                                                key={category} 
                                                title={FIELD_TYPES[category].label}
                                                initialOpen={category === 'basic'}
                                            >
                                                <div className="wpbf-field-buttons">
                                                    {FIELD_TYPES[category].fields.map(field => (
                                                        <Button
                                                            key={field.type}
                                                            className="wpbf-field-button"
                                                            onClick={() => addField(field)}
                                                        >
                                                            <span className="field-icon">{field.icon}</span>
                                                            <span className="field-label">{field.label}</span>
                                                        </Button>
                                                    ))}
                                                </div>
                                            </PanelBody>
                                        ))}
                                    </div>
                                );
                            } else {
                                return <FormSettings formData={formData} setFormData={setFormData} />;
                            }
                        }}
                    </TabPanel>
                </div>

                <div className="wpbf-builder-content">
                    <div className="wpbf-form-header">
                        <TextControl
                            label={__('Form Title', 'wp-betterforms')}
                            value={formData.title}
                            onChange={(title) => setFormData({ ...formData, title })}
                            placeholder={__('Enter form title...', 'wp-betterforms')}
                        />
                        <TextControl
                            label={__('Form Description', 'wp-betterforms')}
                            value={formData.description}
                            onChange={(description) => setFormData({ ...formData, description })}
                            placeholder={__('Enter form description (optional)...', 'wp-betterforms')}
                        />
                    </div>

                    <div className={`wpbf-form-fields ${isDragging ? 'dragging' : ''}`}>
                        {formData.fields.length === 0 ? (
                            <div className="wpbf-empty-state">
                                <h3>{__('No fields yet', 'wp-betterforms')}</h3>
                                <p>{__('Click on a field type from the left sidebar to add it to your form.', 'wp-betterforms')}</p>
                            </div>
                        ) : (
                            formData.fields.map((field, index) => (
                                <FieldItem
                                    key={field.id}
                                    field={field}
                                    index={index}
                                    isSelected={selectedField === field.id}
                                    onSelect={() => setSelectedField(field.id)}
                                    onUpdate={(updates) => updateField(field.id, updates)}
                                    onDelete={() => deleteField(field.id)}
                                    onDragStart={handleDragStart}
                                    onDragEnter={handleDragEnter}
                                    onDragEnd={handleDragEnd}
                                />
                            ))
                        )}
                    </div>
                </div>

                {selectedField && (
                    <div className="wpbf-field-settings">
                        <FieldSettings
                            field={formData.fields.find(f => f.id === selectedField)}
                            onUpdate={(updates) => updateField(selectedField, updates)}
                            onClose={() => setSelectedField(null)}
                            allFields={formData.fields}
                        />
                    </div>
                )}
            </div>
        </div>
    );
};

// Field Item Component
const FieldItem = ({ field, index, isSelected, onSelect, onUpdate, onDelete, onDragStart, onDragEnter, onDragEnd }) => {
    return (
        <div 
            className={`wpbf-field-item ${isSelected ? 'selected' : ''}`}
            onClick={onSelect}
            draggable
            onDragStart={(e) => onDragStart(e, index)}
            onDragEnter={(e) => onDragEnter(e, index)}
            onDragEnd={onDragEnd}
        >
            <div className="field-header">
                <span className="field-type">{field.type}</span>
                <span className="field-label">{field.label}</span>
                {field.required && <span className="required-badge">*</span>}
            </div>
            
            <div className="field-preview">
                {renderFieldPreview(field)}
            </div>
            
            <div className="field-actions">
                <Button isSmall onClick={(e) => { e.stopPropagation(); onDelete(); }}>
                    {__('Delete', 'wp-betterforms')}
                </Button>
            </div>
        </div>
    );
};

// Field Settings Component
const FieldSettings = ({ field, onUpdate, onClose, allFields }) => {
    return (
        <Panel header={__('Field Settings', 'wp-betterforms')}>
            <PanelBody>
                <TextControl
                    label={__('Label', 'wp-betterforms')}
                    value={field.label}
                    onChange={(label) => onUpdate({ label })}
                />
                
                <TextControl
                    label={__('Field Name', 'wp-betterforms')}
                    value={field.name}
                    onChange={(name) => onUpdate({ name: name.replace(/[^a-z0-9_]/gi, '_') })}
                    help={__('Used for form submission. Letters, numbers, and underscores only.', 'wp-betterforms')}
                />
                
                <TextControl
                    label={__('Placeholder', 'wp-betterforms')}
                    value={field.placeholder || ''}
                    onChange={(placeholder) => onUpdate({ placeholder })}
                />
                
                <TextControl
                    label={__('Description', 'wp-betterforms')}
                    value={field.description || ''}
                    onChange={(description) => onUpdate({ description })}
                    help={__('Help text shown below the field.', 'wp-betterforms')}
                />
                
                <ToggleControl
                    label={__('Required', 'wp-betterforms')}
                    checked={field.required}
                    onChange={(required) => onUpdate({ required })}
                />
                
                {(field.type === 'select' || field.type === 'checkbox' || field.type === 'radio') && (
                    <OptionsEditor
                        options={field.options || []}
                        onChange={(options) => onUpdate({ options })}
                    />
                )}
                
                <ConditionalLogicEditor
                    logic={field.conditional_logic}
                    onChange={(conditional_logic) => onUpdate({ conditional_logic })}
                    allFields={allFields.filter(f => f.id !== field.id)}
                />
                
                <Button isSecondary onClick={onClose}>
                    {__('Close Settings', 'wp-betterforms')}
                </Button>
            </PanelBody>
        </Panel>
    );
};

// Form Settings Component
const FormSettings = ({ formData, setFormData }) => {
    const updateSettings = (key, value) => {
        setFormData({
            ...formData,
            settings: {
                ...formData.settings,
                [key]: value
            }
        });
    };
    
    return (
        <div className="wpbf-form-settings">
            <PanelBody title={__('General Settings', 'wp-betterforms')} initialOpen={true}>
                <ToggleControl
                    label={__('Enable AJAX Submission', 'wp-betterforms')}
                    checked={formData.settings.ajax}
                    onChange={(value) => updateSettings('ajax', value)}
                    help={__('Submit form without page reload', 'wp-betterforms')}
                />
                
                <ToggleControl
                    label={__('Enable Honeypot', 'wp-betterforms')}
                    checked={formData.settings.honeypot}
                    onChange={(value) => updateSettings('honeypot', value)}
                    help={__('Add invisible spam protection', 'wp-betterforms')}
                />
                
                <ToggleControl
                    label={__('Save IP Address', 'wp-betterforms')}
                    checked={formData.settings.save_ip}
                    onChange={(value) => updateSettings('save_ip', value)}
                />
                
                <ToggleControl
                    label={__('Save User Agent', 'wp-betterforms')}
                    checked={formData.settings.save_user_agent}
                    onChange={(value) => updateSettings('save_user_agent', value)}
                />
            </PanelBody>
            
            <PanelBody title={__('Confirmation', 'wp-betterforms')} initialOpen={false}>
                <SelectControl
                    label={__('Confirmation Type', 'wp-betterforms')}
                    value={formData.confirmations[0]?.type || 'message'}
                    options={[
                        { label: __('Message', 'wp-betterforms'), value: 'message' },
                        { label: __('Page Redirect', 'wp-betterforms'), value: 'redirect' },
                    ]}
                    onChange={(type) => {
                        const confirmations = [...formData.confirmations];
                        confirmations[0] = { ...confirmations[0], type };
                        setFormData({ ...formData, confirmations });
                    }}
                />
                
                {formData.confirmations[0]?.type === 'message' ? (
                    <textarea
                        className="wpbf-textarea"
                        value={formData.confirmations[0]?.message || ''}
                        onChange={(e) => {
                            const confirmations = [...formData.confirmations];
                            confirmations[0] = { ...confirmations[0], message: e.target.value };
                            setFormData({ ...formData, confirmations });
                        }}
                        placeholder={__('Enter confirmation message...', 'wp-betterforms')}
                        rows="4"
                    />
                ) : (
                    <TextControl
                        label={__('Redirect URL', 'wp-betterforms')}
                        value={formData.confirmations[0]?.redirect_url || ''}
                        onChange={(redirect_url) => {
                            const confirmations = [...formData.confirmations];
                            confirmations[0] = { ...confirmations[0], redirect_url };
                            setFormData({ ...formData, confirmations });
                        }}
                    />
                )}
            </PanelBody>
        </div>
    );
};

// Options Editor for select/checkbox/radio fields
const OptionsEditor = ({ options, onChange }) => {
    const addOption = () => {
        onChange([...options, { label: `Option ${options.length + 1}`, value: `option${options.length + 1}` }]);
    };
    
    const updateOption = (index, key, value) => {
        const newOptions = [...options];
        newOptions[index] = { ...newOptions[index], [key]: value };
        onChange(newOptions);
    };
    
    const removeOption = (index) => {
        onChange(options.filter((_, i) => i !== index));
    };
    
    return (
        <div className="wpbf-options-editor">
            <label>{__('Options', 'wp-betterforms')}</label>
            {options.map((option, index) => (
                <div key={index} className="option-row">
                    <TextControl
                        value={option.label}
                        onChange={(value) => updateOption(index, 'label', value)}
                        placeholder="Label"
                    />
                    <TextControl
                        value={option.value}
                        onChange={(value) => updateOption(index, 'value', value)}
                        placeholder="Value"
                    />
                    <Button isDestructive isSmall onClick={() => removeOption(index)}>×</Button>
                </div>
            ))}
            <Button isSecondary isSmall onClick={addOption}>
                {__('Add Option', 'wp-betterforms')}
            </Button>
        </div>
    );
};

// Conditional Logic Editor
const ConditionalLogicEditor = ({ logic, onChange, allFields }) => {
    const [enabled, setEnabled] = useState(!!logic);
    
    const handleToggle = (value) => {
        setEnabled(value);
        if (value) {
            onChange({
                action: 'show',
                logic_type: 'all',
                conditions: [{ field: '', operator: 'equals', value: '' }]
            });
        } else {
            onChange(null);
        }
    };
    
    return (
        <div className="wpbf-conditional-logic">
            <ToggleControl
                label={__('Enable Conditional Logic', 'wp-betterforms')}
                checked={enabled}
                onChange={handleToggle}
            />
            
            {enabled && logic && (
                <div className="logic-settings">
                    <SelectControl
                        label={__('Action', 'wp-betterforms')}
                        value={logic.action}
                        options={[
                            { label: __('Show', 'wp-betterforms'), value: 'show' },
                            { label: __('Hide', 'wp-betterforms'), value: 'hide' },
                        ]}
                        onChange={(action) => onChange({ ...logic, action })}
                    />
                    
                    <SelectControl
                        label={__('Logic', 'wp-betterforms')}
                        value={logic.logic_type}
                        options={[
                            { label: __('All conditions', 'wp-betterforms'), value: 'all' },
                            { label: __('Any condition', 'wp-betterforms'), value: 'any' },
                        ]}
                        onChange={(logic_type) => onChange({ ...logic, logic_type })}
                    />
                    
                    <p>{__('Conditions:', 'wp-betterforms')}</p>
                    {/* Conditions editor would go here */}
                </div>
            )}
        </div>
    );
};

// Helper function to render field preview
const renderFieldPreview = (field) => {
    switch (field.type) {
        case 'text':
        case 'email':
        case 'number':
        case 'phone':
        case 'url':
        case 'date':
        case 'time':
            return <input type={field.type} placeholder={field.placeholder} disabled />;
        
        case 'textarea':
            return <textarea placeholder={field.placeholder} disabled></textarea>;
        
        case 'select':
            return (
                <select disabled>
                    <option>{field.placeholder || 'Select an option'}</option>
                    {field.options?.map((opt, i) => <option key={i}>{opt.label}</option>)}
                </select>
            );
        
        case 'checkbox':
            return field.options?.map((opt, i) => (
                <label key={i}><input type="checkbox" disabled /> {opt.label}</label>
            ));
        
        case 'radio':
            return field.options?.map((opt, i) => (
                <label key={i}><input type="radio" name={field.name} disabled /> {opt.label}</label>
            ));
        
        default:
            return <div className="field-placeholder">{field.type} field</div>;
    }
};

// Initialize the app
document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('wpbf-form-builder-root');
    if (root) {
        wp.element.render(<FormBuilder />, root);
    }
});
