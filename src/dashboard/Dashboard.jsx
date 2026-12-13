import { __ } from '@wordpress/i18n';
import { dispatch } from '@wordpress/data';
import {
	Card,
	CardHeader,
	CardBody,
	Icon,
	__experimentalVStack as VStack,
	__experimentalHStack as HStack,
	ExternalLink,
	Button,
} from '@wordpress/components';

import {
	shield,
	check,
} from '@wordpress/icons';

function DashboardSidebar() {
	const links = [
		//{ label: __('Plugin Homepage', 'agent-mod'), url: 'https://agentmodwp.com' },
		{ label: __('GitHub Repository', 'agent-mod'), url: 'https://github.com/Arkenon/agent-mod' },
		{ label: __('Report a Bug', 'agent-mod'), url: 'https://wordpress.org/support/plugin/agent-mod' },
		{ label: __('Rate the Plugin', 'agent-mod'), url: 'https://wordpress.org/plugins/agent-mod/#reviews' },
	];

	return (
		<VStack spacing={4} style={{ width: '280px', flexShrink: 0 }}>
			<Button
				variant="primary"
				onClick={() => dispatch('agent-mod/chat').openChat()}
				style={{ width: '100%', justifyContent: 'center' }}
			>
				{__('Chat with Your Agent', 'agent-mod')}
			</Button>
			<Button
				variant="secondary"
				href={window.agentModDashboard?.mcpUrl || ''}
				style={{ width: '100%', justifyContent: 'center' }}
			>
				{__('Connect Claude, Cursor or VS Code', 'agent-mod')}
			</Button>
			<Card>
				<CardBody>
					<VStack spacing={3}>
						<div style={{ textAlign: 'center', padding: '8px 0' }}>
							<img
								src={window.agentModDashboard?.logoUrl || ''}
								alt="AgentMod"
								style={{ maxWidth: '100%', height: 'auto', display: 'block', margin: '0 auto', borderRadius: '6px' }}
							/>
						</div>
						<p style={{ margin: 0, fontSize: '13px', color: '#646970', lineHeight: 1.6 }}>
							{__('AgentMod lets AI work on your WordPress site: from the AI app you already use, or from a chat panel in wp-admin.', 'agent-mod')}
						</p>
					</VStack>
				</CardBody>
			</Card>

			<Card>
				<CardHeader>
					<strong style={{ fontSize: '11px', textTransform: 'uppercase', letterSpacing: '0.5px', color: '#1e1e1e' }}>
						{__('Quick Links', 'agent-mod')}
					</strong>
				</CardHeader>
				<CardBody>
					<VStack spacing={1}>
						{links.map((link, index) => (
							<ExternalLink key={index} href={link.url} style={{ fontSize: '13px', display: 'block' }}>
								{link.label}
							</ExternalLink>
						))}
					</VStack>
				</CardBody>
			</Card>
			<Card style={{
				background: 'linear-gradient(135deg, var(--wp-admin-theme-color, #3858e9) 0%, #7b2ff7 100%)',
				border: 'none'
			}}>
				<CardBody>
					<VStack spacing={3}>
						<HStack spacing={2} alignment="left">
							<Icon icon={shield} size={20} style={{ fill: '#fff' }} />
							<strong style={{ fontSize: '15px', color: '#fff' }}>
								{__('Go Pro', 'agent-mod')}
							</strong>
						</HStack>

						<p style={{ margin: 0, fontSize: '13px', color: 'rgba(255,255,255,0.85)', lineHeight: 1.6 }}>
							{__('Unlock advanced features and take your AI Agents to the next level.', 'agent-mod')}
						</p>

						<VStack spacing={1}>
							{[
								__('AgentMod Hub', 'agent-mod'),
								__('Multi-Agent System', 'agent-mod'),
								__('Agent Tray', 'agent-mod'),
								__('Conversation History', 'agent-mod'),
								__('Additional Abilities (+40)', 'agent-mod'),
								__('AI Skills', 'agent-mod'),
								__('Full-Screen Workspace', 'agent-mod'),
								__('Scheduled Tasks', 'agent-mod'),
								__('Frontend Widgets', 'agent-mod'),
								__('Code Snippets', 'agent-mod'),
								__('Import / Export Tools', 'agent-mod'),
							].map((feature, i) => (
								<HStack key={i} spacing={2} alignment="left">
									<Icon icon={check} size={14} style={{ fill: '#fff', flexShrink: 0 }} />
									<span style={{ fontSize: '12px', color: 'rgba(255,255,255,0.9)' }}>{feature}</span>
								</HStack>
							))}
						</VStack>

						<Button
							style={{
								background: '#fff',
								color: 'var(--wp-admin-theme-color, #3858e9)',
								fontWeight: 600,
								width: '100%',
								justifyContent: 'center',
								border: 'none',
							}}
							href="https://agentmodwp.com/pro-features/"
							target="_blank"
						>
							{__('Upgrade to Pro →', 'agent-mod')}
						</Button>
					</VStack>
				</CardBody>
			</Card>
			<Card>
				<CardBody>
					<VStack spacing={3} alignment="center">
						<p style={{ margin: 0, fontSize: '13px', color: '#646970', textAlign: 'center', lineHeight: 1.5 }}>
							{__('Enjoying the plugin? Consider giving it a ⭐ on WordPress.org!', 'agent-mod')}
						</p>
						<Button variant="primary" href="https://wordpress.org/support/plugin/agent-mod/reviews/#new-post" target="_blank">
							{__('Leave a Review', 'agent-mod')}
						</Button>
					</VStack>
				</CardBody>
			</Card>
		</VStack>
	);
}

export default function Dashboard() {
	return (
		<div className="agent-mod-dashboard-container">
			<div className="agent-mod-dashboard">
				<div className="agent-mod-dashboard__app">
					<div className="agent-mod-dashboard__header">
						<h1>{__('Welcome to AgentMod', 'agent-mod')}</h1>
						<p className="agent-mod-dashboard__subtitle">
							{__('AI agent, chatbot and MCP server for WordPress.', 'agent-mod')}
						</p>
					</div>

					<div className="agent-mod-dashboard__layout">
						<div className="agent-mod-dashboard__main">
							<div className="agent-mod-dashboard__description">
								<p>
									{__('Let AI write posts and pages, edit blocks, manage media, comments, menus, plugins, themes, users and settings, always within the limits you set. Connect Claude, Cursor, VS Code or another AI app through MCP and use the subscription you already pay for, or chat with an AI agent right here in wp-admin with your own AI provider API key.', 'agent-mod')}
								</p>

								<div style={{ marginTop: '32px', padding: '16px 20px', borderRadius: '8px', border: '1px dashed var(--wp-admin-theme-color, #3858e9)', background: 'rgba(56,88,233,0.04)' }}>
									<HStack spacing={2} alignment="left" justify="flex-start">
										<strong style={{ fontSize: '14px', color: 'var(--wp-admin-theme-color, #3858e9)' }}>
											{__('🎉 Limited-Time Offer:', 'agent-mod')}
										</strong>
										<span style={{ fontSize: '13px', color: '#3c434a' }}>
											{__('Use coupon', 'agent-mod')}{' '}
											<strong>WP50</strong>{' '}
											{__('for 50% off AgentMod Pro.', 'agent-mod')}
										</span>
									</HStack>
									<HStack spacing={3} alignment="left" justify="flex-start" style={{ marginTop: '10px' }}>
										<Button
											variant="primary"
											href="https://agentmodwp.com/pro-features/"
											target="_blank"
										>
											{__('Claim 50% Discount', 'agent-mod')}
										</Button>
										<span style={{ fontSize: '11px', color: '#8c8f94' }}>
											{__('Valid until December 31, 2026. For new customers only, one-time use per customer.', 'agent-mod')}
										</span>
									</HStack>
								</div>

								<h3 style={{ marginTop: '32px', marginBottom: '4px', fontSize: '16px', fontWeight: 600, color: '#1e1e1e' }}>
									{__('The Full-Screen AI Workspace (Pro)', 'agent-mod')}
								</h3>
								<p style={{ margin: '0 0 16px', fontSize: '13px', color: '#646970' }}>
									{__('Manage agents, skills, widgets, snippets and scheduled tasks in one distraction-free screen.', 'agent-mod')}
								</p>
								<div style={{ marginBottom: '32px', overflow: 'hidden', borderRadius: '8px', border: '1px solid #e2e4e7', boxShadow: '0 1px 3px rgba(0,0,0,0.04)' }}>
									<img
										src={window.agentModDashboard?.workspaceUrl || ''}
										alt={__('AgentMod Pro Full-Screen AI Workspace', 'agent-mod')}
										style={{ display: 'block', width: '100%', height: 'auto' }}
									/>
								</div>

								<h3 style={{ marginTop: '32px', marginBottom: '16px', fontSize: '16px', fontWeight: 600, color: '#1e1e1e' }}>
									{__('Free vs. Pro Features', 'agent-mod')}
								</h3>

								<div style={{ marginBottom: '32px', overflow: 'hidden', borderRadius: '8px', border: '1px solid #e2e4e7', boxShadow: '0 1px 3px rgba(0,0,0,0.04)' }}>
									<table style={{ width: '100%', borderCollapse: 'collapse', textAlign: 'left', fontSize: '13px' }}>
										<thead>
											<tr style={{ backgroundColor: '#f6f7f7', borderBottom: '1px solid #e2e4e7' }}>
												<th style={{ padding: '12px 16px', fontWeight: 600, color: '#1e1e1e' }}>{__('Feature', 'agent-mod')}</th>
												<th style={{ padding: '12px 16px', fontWeight: 600, color: '#1e1e1e', width: '20%', textAlign: 'center' }}>{__('Free', 'agent-mod')}</th>
												<th style={{ padding: '12px 16px', fontWeight: 600, color: 'var(--wp-admin-theme-color, #3858e9)', width: '20%', textAlign: 'center' }}>{__('Pro', 'agent-mod')}</th>
											</tr>
										</thead>
										<tbody>
											{[
												{ feature: __('MCP Server (Claude, Cursor, VS Code)', 'agent-mod'), free: true, pro: true },
												{ feature: __('Read-only, Drafts-only and Full access modes', 'agent-mod'), free: true, pro: true },
												{ feature: __('100+ Site Tools (content, blocks, media, comments, menus, plugins, users)', 'agent-mod'), free: true, pro: true },
												{ feature: __('AI Engine & Orchestration', 'agent-mod'), free: true, pro: true },
												{ feature: __('Multiple Tool Calls', 'agent-mod'), free: true, pro: true },
												{ feature: __('Admin Chat Widget', 'agent-mod'), free: true, pro: true },
												{ feature: __('Safety Guardrails', 'agent-mod'), free: true, pro: true },
												{ feature: __('Hard Limits (Cost Control)', 'agent-mod'), free: true, pro: true },
												{ feature: __('AgentMod Hub', 'agent-mod'), free: false, pro: true },
												{ feature: __('Full-Screen AI Workspace', 'agent-mod'), free: false, pro: true },
												{ feature: __('Multi-Agent System', 'agent-mod'), free: false, pro: true },
												{ feature: __('Agent Tray', 'agent-mod'), free: false, pro: true },
												{ feature: __('Conversation History', 'agent-mod'), free: false, pro: true },
												{ feature: __('Additional Pro Tools (+40)', 'agent-mod'), free: false, pro: true },
												{ feature: __('Custom AI Skills', 'agent-mod'), free: false, pro: true },
												{ feature: __('Scheduled Tasks', 'agent-mod'), free: false, pro: true },
												{ feature: __('Code Snippets', 'agent-mod'), free: false, pro: true },
												{ feature: __('Frontend Widgets', 'agent-mod'), free: false, pro: true },
												{ feature: __('Import / Export Tools', 'agent-mod'), free: false, pro: true }
											].map((row, index, arr) => (
												<tr key={index} style={{ borderBottom: index === arr.length - 1 ? 'none' : '1px solid #f0f0f1', backgroundColor: index % 2 === 0 ? '#fff' : '#fafafa' }}>
													<td style={{ padding: '12px 16px', color: '#3c434a', fontWeight: row.free ? 400 : 500 }}>{row.feature}</td>
													<td style={{ padding: '12px 16px', textAlign: 'center' }}>
														{row.free ? <span style={{ color: '#00a32a', fontWeight: 'bold', fontSize: '16px' }}>✓</span> : <span style={{ color: '#8c8f94', fontWeight: 'bold' }}>—</span>}
													</td>
													<td style={{ padding: '12px 16px', textAlign: 'center' }}>
														{row.pro ? <span style={{ color: 'var(--wp-admin-theme-color, #3858e9)', fontWeight: 'bold', fontSize: '16px' }}>✓</span> : <span style={{ color: '#8c8f94', fontWeight: 'bold' }}>—</span>}
													</td>
												</tr>
											))}
										</tbody>
									</table>
								</div>

								
							</div>
						</div>
						<DashboardSidebar />
					</div>
				</div>
			</div>
		</div>

	);
}
