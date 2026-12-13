/**
 * Access mode picker for the MCP server.
 *
 * @package    AgentMod
 * @subpackage McpSettings
 * @since      1.4.0
 */
import { __ } from '@wordpress/i18n';
import { RadioControl } from '@wordpress/components';

export const MCP_MODES = [
	{
		value: 'readonly',
		label: __( 'Read only', 'agent-mod' ),
		help: __( 'AI apps can read posts, pages, settings and site information. They cannot change anything.', 'agent-mod' ),
	},
	{
		value: 'drafts',
		label: __( 'Drafts only (recommended)', 'agent-mod' ),
		help: __( 'AI apps can read everything and write posts and pages as drafts for you to review. Published content, plugins, themes, users and settings stay untouched.', 'agent-mod' ),
	},
	{
		value: 'full',
		label: __( 'Full access', 'agent-mod' ),
		help: __( 'AI apps can use every AgentMod tool your account is allowed to use, including publishing, plugins, themes, users and settings. Most AI apps ask you before running a tool that deletes or overwrites data.', 'agent-mod' ),
	},
];

export default function McpModeControl( { value, onChange, disabled = false } ) {
	const current = MCP_MODES.find( ( m ) => m.value === value );

	return (
		<RadioControl
			label={ __( 'Access mode', 'agent-mod' ) }
			help={ current?.help }
			selected={ value }
			options={ MCP_MODES.map( ( m ) => ( { label: m.label, value: m.value } ) ) }
			onChange={ onChange }
			disabled={ disabled }
		/>
	);
}
