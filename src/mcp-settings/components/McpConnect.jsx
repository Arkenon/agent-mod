/**
 * Connect an AI app: creates a connection password (a WordPress Application
 * Password) and shows ready-to-paste configuration for common MCP clients.
 * The plain password is only available right after it is created.
 *
 * @package    AgentMod
 * @subpackage McpSettings
 * @since      1.4.0
 */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useCopyToClipboard } from '@wordpress/compose';
import { Button, Notice, TabPanel } from '@wordpress/components';
import { createMcpPassword } from '../api';

const SERVER_KEY = 'agentmod';

/**
 * Configuration snippets for each supported client.
 *
 * @param {string} endpoint MCP endpoint URL.
 * @param {Object} creds    { username, password, token }.
 * @return {Array} Client tabs.
 */
function clientSnippets( endpoint, creds ) {
	const auth = `Basic ${ creds.token }`;
	const json = ( value ) => JSON.stringify( value, null, 2 );

	return [
		{
			name: 'claude-code',
			title: __( 'Claude Code', 'agent-mod' ),
			hint: __( 'Run this command in your terminal.', 'agent-mod' ),
			code: `claude mcp add --transport http ${ SERVER_KEY } ${ endpoint } --header "Authorization: ${ auth }"`,
		},
		{
			name: 'claude-desktop',
			title: __( 'Claude Desktop', 'agent-mod' ),
			hint: __( 'In Claude Desktop open Settings → Developer → Edit Config, add this to claude_desktop_config.json and restart Claude. Node.js must be installed.', 'agent-mod' ),
			code: json( {
				mcpServers: {
					[ SERVER_KEY ]: {
						command: 'npx',
						args: [ '-y', '@automattic/mcp-wordpress-remote@latest' ],
						env: {
							WP_API_URL: endpoint,
							WP_API_USERNAME: creds.username,
							WP_API_PASSWORD: creds.password,
						},
					},
				},
			} ),
		},
		{
			name: 'cursor',
			title: __( 'Cursor', 'agent-mod' ),
			hint: __( 'Add this to ~/.cursor/mcp.json (or .cursor/mcp.json in a project).', 'agent-mod' ),
			code: json( {
				mcpServers: {
					[ SERVER_KEY ]: { url: endpoint, headers: { Authorization: auth } },
				},
			} ),
		},
		{
			name: 'vscode',
			title: __( 'VS Code', 'agent-mod' ),
			hint: __( 'Add this to .vscode/mcp.json in your workspace.', 'agent-mod' ),
			code: json( {
				servers: {
					[ SERVER_KEY ]: { type: 'http', url: endpoint, headers: { Authorization: auth } },
				},
			} ),
		},
		{
			name: 'other',
			title: __( 'Other apps', 'agent-mod' ),
			hint: __( 'Any MCP client that supports the Streamable HTTP transport with custom headers can connect with these details.', 'agent-mod' ),
			code: [
				`URL: ${ endpoint }`,
				`Header: Authorization: ${ auth }`,
				`${ __( 'Username', 'agent-mod' ) }: ${ creds.username }`,
				`${ __( 'Application Password', 'agent-mod' ) }: ${ creds.password }`,
			].join( '\n' ),
		},
	];
}

export function CopyBlock( { text } ) {
	const [ copied, setCopied ] = useState( false );
	const ref = useCopyToClipboard( text, () => {
		setCopied( true );
		setTimeout( () => setCopied( false ), 2000 );
	} );

	return (
		<div className="agent-mod-mcp__code">
			<pre>{ text }</pre>
			<Button variant="secondary" size="compact" ref={ ref }>
				{ copied ? __( 'Copied!', 'agent-mod' ) : __( 'Copy', 'agent-mod' ) }
			</Button>
		</div>
	);
}

export default function McpConnect( { endpoint, appPasswords, onCreated } ) {
	const [ creds, setCreds ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );

	if ( appPasswords && ! appPasswords.available ) {
		return (
			<Notice status="warning" isDismissible={ false }>
				{ appPasswords.message }
			</Notice>
		);
	}

	const create = async () => {
		setBusy( true );
		setError( '' );
		try {
			const created = await createMcpPassword();
			setCreds( created );
			if ( onCreated ) {
				onCreated( created );
			}
		} catch ( e ) {
			setError( e?.message || __( 'Could not create the connection password.', 'agent-mod' ) );
		} finally {
			setBusy( false );
		}
	};

	return (
		<div className="agent-mod-mcp__connect">
			{ error && (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) }
			{ ! creds ? (
				<>
					<p>
						{ __( 'AI apps sign in with a connection password (a WordPress Application Password for your account). They act as you, with your permissions, within the access mode above.', 'agent-mod' ) }
					</p>
					<Button variant="primary" isBusy={ busy } disabled={ busy } onClick={ create }>
						{ __( 'Create connection password', 'agent-mod' ) }
					</Button>
				</>
			) : (
				<>
					<Notice status="warning" isDismissible={ false }>
						{ __( 'Copy your configuration now. The password is shown only once; if you lose it, create a new one.', 'agent-mod' ) }
					</Notice>
					<TabPanel className="agent-mod-mcp__clients" tabs={ clientSnippets( endpoint, creds ) }>
						{ ( tab ) => (
							<>
								<p className="agent-mod-mcp__hint">{ tab.hint }</p>
								<CopyBlock text={ tab.code } />
							</>
						) }
					</TabPanel>
					<p className="agent-mod-mcp__hint">
						{ __( 'Then ask your AI app something like: "List my last five posts on my WordPress site" or "Write a draft post about our summer sale".', 'agent-mod' ) }
					</p>
				</>
			) }
		</div>
	);
}
