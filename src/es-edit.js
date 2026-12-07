
/**
 * WordPress dependencies
 */
import {
    Button,
    Icon,
    Notice,
    PanelBody,
    TextareaControl,
    TextControl,
    Placeholder,
    ButtonGroup,
    ResizableBox,
    SelectControl,
} from '@wordpress/components';

import {
    BlockIcon,
    InspectorControls,
} from '@wordpress/block-editor';

import classnames from 'classnames';
import { compose } from '@wordpress/compose';
import { withSelect } from '@wordpress/data';
import { Component } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

const el = wp.element.createElement;

const edusharing_icon = el('svg', { width: 28, height: 20 },
    el('polygon', { fill:'#3162A7', points: "2.748,19.771 0.027,15.06 2.748,10.348 8.188,10.348 10.908,15.06 8.188,19.771" } ),
    el('polygon', { fill:'#7F91C3', points: "11.776,14.54 9.056,9.829 11.776,5.117 17.218,5.117 19.938,9.829 17.218,14.54" } ),
    el('polygon', { fill:'#C1C6E3', points: "2.721,9.423 0,4.712 2.721,0 8.161,0 10.882,4.712 8.161,9.423" } )
);

// The repository ticket is kept in memory only (never in post meta, where it would be public).
// All blocks in the editor share one request.
let ticketPromise = null;
const fetchTicket = ( refresh = false ) => {
    if ( refresh || ! ticketPromise ) {
        ticketPromise = wp.apiFetch( { path: 'edusharing/v1/getTicket/' } )
            .then( ( ticket ) => ( typeof ticket === 'string' ? ticket : '' ) )
            .catch( () => '' );
    }
    return ticketPromise;
};

// The repository's permission to create a usage of a node.
const PUBLISH_PERMISSION = 'CCPublish';

/** The resource IDs of the edu-sharing blocks in the editor, in document order, by client ID. */
const resourceIdsInEditor = () => {
    const editor = wp.data.select( 'core/block-editor' );
    return editor.getClientIdsWithDescendants()
        .map( ( clientId ) => editor.getBlock( clientId ) )
        .filter( ( block ) => block && block.name === 'es/edusharing-block' && block.attributes.resourceId )
        .map( ( block ) => ( { clientId: block.clientId, resourceId: block.attributes.resourceId } ) );
};

/**
 * A resource ID no other block of the post uses: a post holds one usage per block, identified by
 * the post ID and the block's resource ID.
 */
const newResourceId = () => {
    const postId = wp.data.select( 'core/editor' ).getCurrentPostId();
    const used = new Set( resourceIdsInEditor().map( ( block ) => block.resourceId ) );
    let resourceId;
    do {
        resourceId = parseInt( String( postId ?? '' ) + ( Math.floor( Math.random() * 90000 ) + 10000 ), 10 );
    } while ( used.has( resourceId ) );
    return resourceId;
};

/** A dimension of the node, or undefined if it has none (e.g. a text file). */
const dimension = ( value ) => {
    const number = parseInt( value, 10 );
    return Number.isNaN( number ) ? undefined : number;
};

class esEdit extends Component {
    constructor( { attributes } ) {
        super( ...arguments );
        this.toggleIsEditing = this.toggleIsEditing.bind( this );
        this.updateWidth = this.updateWidth.bind( this );
        this.updateHeight = this.updateHeight.bind( this );
        this.updateDimensions = this.updateDimensions.bind( this );

        this.state = {
            isEditing: ! attributes.previewImg,
            isFocus: '',
            repoTicket: '',
            ticketLoaded: false,
            applyError: '',
        };
    }

    componentDidMount() {
        const { attributes, setAttributes } = this.props;
        this.mounted = true;
        //for existing objects, switch to the preview url. this allows viewing of the object without permissions.
        if(attributes.previewUrl){
            setAttributes( { previewImg: attributes.previewUrl } );
        }
        this.ensureUniqueResourceId();
        fetchTicket().then( ( repoTicket ) => {
            if ( this.mounted ) {
                this.setState( { repoTicket, ticketLoaded: true } );
            }
        } );
    }

    componentDidUpdate( prevProps ) {
    }

    /**
     * A copy of a block (duplicated, or pasted into the same post) has the original's resource ID
     * and would share its usage: the copy gets an ID of its own, so that saving creates a usage
     * for it. The first block in the post keeps the ID.
     */
    ensureUniqueResourceId() {
        const { attributes, setAttributes, clientId } = this.props;
        if ( ! attributes.resourceId || ! clientId ) {
            return;
        }
        const first = resourceIdsInEditor().find( ( block ) => block.resourceId === attributes.resourceId );
        if ( first && first.clientId !== clientId ) {
            // Not an undo step of its own: undoing the duplication removes the copy anyway.
            wp.data.dispatch( 'core/block-editor' ).__unstableMarkNextChangeAsNotPersistent?.();
            setAttributes( { resourceId: newResourceId() } );
        }
    }

    componentWillUnmount() {
        // No usage is deleted here: a block also unmounts when the editor switches to the code
        // editor or the preview device, and a removed block may come back through undo. The
        // usages follow the saved post (es_sync_post_usages on the server).
        this.mounted = false;
    }

    //toggles the placeholder
    toggleIsEditing() {
        this.setState( {
            isEditing: ! this.state.isEditing,
        } );
    }

    updateWidth( width ) {
        this.props.setAttributes( {
            objectWidth: parseInt( width, 10 )
        } );
    }

    updateHeight( height ) {
        this.props.setAttributes( {
            objectHeight: parseInt( height, 10 ),
        } );
    }

    updateDimensions( objectWidth = undefined, objectHeight = undefined ) {
        return () => {
            this.props.setAttributes( { objectWidth, objectHeight } );
        };
    }

    listener = (event) => {
        const { attributes, setAttributes } = this.props;
        if (event.data.event === "APPLY_NODE") {
            const node = event.data.data;
            win.close();
            //remove event listener so only this block updates
            window.removeEventListener('message', this.listener, false );
            // Saving the post creates the usage, as the user who saves: the repository refuses it
            // for an object the user may not publish. Say so now instead of taking the object.
            if ( Array.isArray( node.access ) && ! node.access.includes( PUBLISH_PERMISSION ) ) {
                this.setState( {
                    applyError: __( 'Du darfst dieses Objekt nicht veröffentlichen (es fehlt das Veröffentlichungsrecht im Repository). Es wurde nicht eingefügt.', 'edusharing' ),
                } );
                return;
            }
            // The usage of a replaced object is deleted, and the new one created, when the post
            // is saved.
            let height, width;
            const url = node.objectUrl;
            const version = node.properties["ccm:version"]?.[0] || node.properties['cclom:version']?.[0] || null;

            const repoID = node.parent.repo;
            if(!node.properties["ccm:height"]){
                height = '';
                width = '';
            }else{
                height = node.properties["ccm:height"][0];
                width = node.properties["ccm:width"][0];
            }
            let title = node.title;
            if(!title){
                title = node.properties["cm:name"];
            }
            //set the attributes from the node object
            const nodeAttributes = {
                previewImg: node.preview.url,
                nodeID: node.ref.id,
                objectUrl: url,
                objectVersion: version,
                objectHeight: dimension( height ),
                objectWidth: dimension( width ),
                orgHeight: dimension( height ),
                orgWidth: dimension( width ),
                objectTitle: title.toString(),
                objectCaption: node.description,
                resourceId: newResourceId(),
                mimeType: node.mimetype,
                mediaType: node.mediatype,
                hideObj: 'block', //toggles the close-button on the placeholder
            };
            this.setState( { applyError: '' } );
            setAttributes(nodeAttributes);
        }
    }

    //open the repo & get data
    open_repo(repoDomain) {
        if ( this.state.isEditing ) {
            this.toggleIsEditing();
        }

        //Window-Event-Listener gets the Objects data and sets the usage
        window.addEventListener('message',this.listener, false);

        // Always fetch a fresh ticket: a cached one may have expired in the repository.
        fetchTicket( true ).then( ( repoTicket ) => {
            if ( this.mounted ) {
                this.setState( { repoTicket, ticketLoaded: true } );
            }
            let url = repoDomain + '/components/search?&applyDirectories=true&reurl=WINDOW&ticket=' + encodeURIComponent( repoTicket );
            window.win = window.open(url);
        } );
    }

    render() {
        const { applyError } = this.state;
        if ( ! applyError ) {
            return this.renderBlock();
        }
        return (
            <React.Fragment>
                <Notice status="error" className="es-apply-error" onRemove={ () => this.setState( { applyError: '' } ) }>
                    { applyError }
                </Notice>
                { this.renderBlock() }
            </React.Fragment>
        );
    }

    renderBlock() {
        const {isEditing, repoTicket, ticketLoaded} = this.state;
        const {
            attributes,
            setAttributes,
            toggleSelection,
            isSelected,
            className,
        } = this.props;
        const {
            repoDomain,
            previewImg,
            objectTitle,
            objectWidth,
            objectHeight
        } = attributes;

        const currentWidth = objectWidth;
        const currentHeight = objectHeight;

        const es_placeholder = (
            <Placeholder
                className='es-placeholder'
                icon={ <BlockIcon icon={ edusharing_icon } /> }
                label="Edusharing"
            >
                <div className='es'>
                    <button className='close' style={{display: attributes.hideObj}} onClick={ this.toggleIsEditing }><Icon icon="no-alt" /></button>
                    <p className='es-placeholder'>{__('Öffne das Repository um ein Edusharing-Objekt einzufügen', 'edusharing')}</p>
                    <Button onClick={ () => {
                        this.open_repo(repoDomain)
                    }}>
                        {__('Öffne Repository', 'edusharing')}
                    </Button>
                </div>
            </Placeholder>
        )

        //show placeholder
        if ( isEditing || ! previewImg ) {
            return (
                <React.Fragment>
                    { es_placeholder }
                </React.Fragment>
            );
        }

        const classes = classnames( className, {
            'is-focused': isSelected,
        } );

        const getInspectorControls = (width, height) => (
            <InspectorControls>
                <div className='es'>
                    <PanelBody title={ __( 'Edusharing Einstellungen', 'edusharing') }>
                        <TextControl
                            label={ __( 'Titel' ) }
                            value={ objectTitle }
                            onChange={ function(changes){
                                setAttributes({ objectTitle: changes });
                            } }
                        />
                        {/*only show resize options when object has a size*/}
                        { width && (
                            <div className="block-library-image__dimensions">
                                <p className="block-library-image__dimensions__row">
                                    { __( 'Image Dimensions' ) }
                                </p>
                                <div className="block-library-image__dimensions__row">
                                    <TextControl
                                        type="number"
                                        className="block-library-image__dimensions__width"
                                        label={ __( 'Width' ) }
                                        value={ objectWidth || width || '' }
                                        min={ 1 }
                                        onChange={ this.updateWidth }
                                    />
                                    <TextControl
                                        type="number"
                                        className="block-library-image__dimensions__height"
                                        label={ __( 'Height' ) }
                                        value={ objectHeight || height || '' }
                                        min={ 1 }
                                        onChange={ this.updateHeight }
                                    />
                                </div>
                                <div className="block-library-image__dimensions__row">
                                    <ButtonGroup aria-label={ __( 'Image Size' ) }>
                                        { [ 25, 50, 75, 100 ].map( ( scale ) => {
                                            const scaledWidth = Math.round( width * ( scale / 100 ) );
                                            const scaledHeight = Math.round( height * ( scale / 100 ) );
                                            return (
                                                <Button
                                                    key={ scale }
                                                    isSmall
                                                    onClick={ this.updateDimensions( scaledWidth, scaledHeight ) }
                                                >
                                                    { scale }%
                                                </Button>
                                            );
                                        } ) }
                                    </ButtonGroup>
                                    <Button
                                        isSmall
                                        onClick={ this.updateDimensions(width, height) }
                                    >
                                        { __( 'Reset' ) }
                                    </Button>
                                </div>
                            </div>
                        )}

                        <TextareaControl
                            label="Caption"
                            value={ attributes.objectCaption }
                            onChange={ function(changes){
                                setAttributes({ objectCaption: changes });
                            } }
                        />
                        <div>
                            <p className='es-placeholder'>{__('Edusharing-Objekt ändern:', 'edusharing')}</p>
                            <Button onClick={() => {
                                this.open_repo(repoDomain)
                            }}>
                                {__('Öffne Repository', 'edusharing')}
                            </Button>
                        </div>
                    </PanelBody>
                </div>
            </InspectorControls>
        );

        const getSimpleInspectorControls = () => (
            <InspectorControls>
                <div className='es'>
                    <PanelBody title={ __( 'Edusharing Einstellungen', 'edusharing') }>
                        <TextControl
                            label={ __( 'Titel' ) }
                            value={ objectTitle }
                            onChange={ function(changes){
                                setAttributes({ objectTitle: changes });
                            } }
                        />
                        <TextareaControl
                            label="Caption"
                            value={ attributes.objectCaption }
                            onChange={ function(changes){
                                setAttributes({ objectCaption: changes });
                            } }
                        />
                        <TextControl
                            type="number"
                            className="block-library-image__dimensions__width"
                            label={ __( 'Width' ) }
                            value={ objectWidth || '' }
                            min={ 1 }
                            onChange={ this.updateWidth }
                        />
                        <div>
                            <p className='es-placeholder'>{__('Edusharing-Objekt ändern:', 'edusharing')}</p>
                            <Button onClick={() => {
                                this.open_repo(repoDomain)
                            }}>
                                {__('Öffne Repository', 'edusharing')}
                            </Button>
                        </div>
                    </PanelBody>
                </div>
            </InspectorControls>
        );

        const getSavedSearchInspectorControls = () => (
            <InspectorControls>
                <div className='es'>
                    <PanelBody title={__('Edusharing Einstellungen', 'edusharing')}>
                        <TextControl
                            label={__('Titel')}
                            value={objectTitle}
                            onChange={function (changes) {
                                setAttributes({ objectTitle: changes });
                            }}
                        />
                        <TextareaControl
                            label="Caption"
                            value={attributes.objectCaption}
                            onChange={function (changes) {
                                setAttributes({ objectCaption: changes });
                            }}
                        />
                        <TextControl
                            type="number"
                            label={__('Maximum number of results')}
                            value={attributes.maxItems}
                            min={1}
                            onChange={(newValue) => {
                                setAttributes({ maxItems: parseInt(newValue, 10) });
                            }}
                        />
                        <SelectControl
                            label={__('Sort by')}
                            value={attributes.sortBy}
                            options={
                                [
                                    { value: 'cm:modified', label: __('Most recently changed') },
                                    { value: 'score', label: __('Relevance') },
                                ]
                            }
                            onChange={(newValue) => {
                                setAttributes({ sortBy: newValue });
                            }}
                        />
                        {/*
                        // Currently only one view is implemented. Uncomment this, when different
                        // views become available.
                        <SelectControl
                            label={__('View')}
                            value={attributes.view}
                            options={
                                [
                                    { value: 'tiles', label: __('Tiles') },
                                    { value: 'list', label: __('List') },
                                ]
                            }
                            onChange={(newValue) => {
                                setAttributes({ view: newValue });
                            }}
                        /> */}
                        <div>
                            <p className='es-placeholder'>{__('Edusharing-Objekt ändern:', 'edusharing')}</p>
                            <Button onClick={() => {
                                this.open_repo(repoDomain)
                            }}>
                                {__('Öffne Repository', 'edusharing')}
                            </Button>
                        </div>
                    </PanelBody>
                </div>
            </InspectorControls>
        );

        // Only show the error once the ticket request has finished, to avoid flashing it on load.
        if(ticketLoaded && !repoTicket){
            return(
                <React.Fragment>
                    <div className={'eduObject'} style={{maxWidth: objectWidth}}>
                        { getSimpleInspectorControls() }
                        <div className={'esTitle'} onDoubleClick={ this.toggleIsEditing }>
                            <Icon className={'esIcon'} icon={edusharing_icon} />
                            <p>{__('Error: No connection to edu-sharing repository.', 'edusharing')}</p>
                        </div>
                    </div>
                </React.Fragment>
            )
        }

        if(attributes.mediaType == 'link'){
            return(
                <React.Fragment>
                    <div className={'eduObject'} style={{maxWidth: objectWidth}}>
                        { getSimpleInspectorControls() }
                        <div className={'esTitle'} onDoubleClick={ this.toggleIsEditing }>
                            <Icon className={'esIcon'} icon={edusharing_icon} />
                            <Icon icon="admin-links" />
                            <p>{attributes.objectTitle}</p>
                        </div>
                        <p>{attributes.objectCaption}</p>
                    </div>
                </React.Fragment>
            )
        }

        if(attributes.mediaType == 'file-pdf'){
            return(
                <React.Fragment>
                    <div className={'eduObject'}>
                        { getSimpleInspectorControls() }
                        <div className={'esTitle'} onDoubleClick={ this.toggleIsEditing }>
                            <Icon className={'esIcon'} icon={edusharing_icon} />
                            <Icon icon="media-document" />
                            <p>{attributes.objectTitle}</p>
                        </div>
                        <p>{attributes.objectCaption}</p>
                    </div>
                </React.Fragment>
            )
        }

        if((attributes.mimeType == 'directory' || attributes.mediaType == 'folder')){
            return (
                <div className={'eduObject'}>
                    { getSimpleInspectorControls() }
                    <div className={'folder esTitle'} onDoubleClick={ this.toggleIsEditing }>
                        <Icon className={'esIcon'} icon={edusharing_icon} />
                        {/* <Icon className={'folderIcon'} icon="arrow-right-alt2" /> */}
                        <Icon icon="portfolio" />
                        <p>{attributes.objectTitle}</p>
                    </div>
                    <p>{attributes.objectCaption}</p>

                </div>
            );
        }

        if (attributes.mediaType === 'saved_search') {
            // Set default values. This is done here since default values defined in
            // `registerBlockType` will not be sent to the render callback and defaults defined in
            // `register_block_type` will not be available here.
            const defaults = {
                maxItems: 5,
                sortBy: 'score',
                // view: 'tiles',
            };
            const newValues = {};
            for (const key in defaults) {
                if (attributes[key] === undefined) {
                    newValues[key] = defaults[key];
                }
            }
            setAttributes(newValues);
            return (
                <div className={'eduObject'}>
                    {getSavedSearchInspectorControls()}
                    <div className={'esTitle'} onDoubleClick={this.toggleIsEditing}>
                        <Icon className={'esIcon'} icon={edusharing_icon} />
                        <Icon icon="search" />
                        <p>{attributes.objectTitle}</p>
                    </div>
                    <p>{attributes.objectCaption}</p>
                </div>
            );
        }

        //normal return for resizable objects
        return (
            <div className={'eduObject'}>
                { getInspectorControls(attributes.orgWidth, attributes.orgHeight) }
                <figure className={ classes + ' wp-block-image'}>
                    <ResizableBox
                        size={ {
                            width: objectWidth,
                            height: objectHeight,
                        } }
                        minHeight="50"
                        minWidth="50"
                        maxWidth="1280"
                        enable={ {
                            top: false,
                            right: true,
                            bottom: true,
                            left: false,
                            topRight: false,
                            bottomRight: true,
                            bottomLeft: false,
                            topLeft: false,
                        } }
                        lockAspectRatio
                        onResizeStart={ () => {
                            toggleSelection( false );
                        } }
                        onResizeStop={ ( event, direction, elt, delta ) => {
                            setAttributes( {
                                objectWidth: parseInt( currentWidth + delta.width, 10 ),
                                objectHeight: parseInt( currentHeight + delta.height, 10 ),
                            } );
                            toggleSelection( true );
                        } }
                    >
                        <img src={ attributes.previewImg } height={objectHeight} width={objectWidth} onDoubleClick={ this.toggleIsEditing }/>
                        <div className={'esTitle'} onDoubleClick={ this.toggleIsEditing }>
                            <Icon className={'esIcon'} icon={edusharing_icon} />
                            {attributes.objectTitle}
                        </div>
                    </ResizableBox>
                    <p>{attributes.objectCaption}</p>
                </figure>
            </div>
        );
    }
}

export default compose( [
    withSelect( ( select, props ) => {
        const { getSettings } = select( 'core/block-editor' );
        const { repoDomain } = props.attributes;
        return {
            repoDomain: repoDomain,
        };
    } ),
] )( esEdit );
