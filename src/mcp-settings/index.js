import { createRoot } from '@wordpress/element';
import McpSettings from './McpSettings';
import './style.scss';

document.addEventListener( 'DOMContentLoaded', () => {
	const root = document.getElementById( 'agent-mod-mcp-root' );
	if ( root ) {
		createRoot( root ).render( <McpSettings /> );
	}
} );
