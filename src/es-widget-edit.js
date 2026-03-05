import { __ } from '@wordpress/i18n';
import { TextareaControl, Placeholder } from '@wordpress/components';

export default function esWidgetEdit({ attributes, setAttributes }) {
    return (
        <Placeholder
            label={__('Edu-Sharing Widget', 'edusharing')}
            instructions={__('Please insert your Widget snippet in the text box.', 'edusharing')}
        >
            <div style={{ width: '100%' }}>
                <TextareaControl
                    value={attributes.html || ''}
                    onChange={(next) => setAttributes({ html: next })}
                    rows={6}
                    style={{ width: '100%' }}
                />
            </div>
        </Placeholder>
    );
}
