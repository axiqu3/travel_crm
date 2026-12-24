<?php
require_once(__DIR__ . "/../../includes/db.php");
require_once(__DIR__ . "/../../includes/auth.php");
check_auth('admin');

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Fetch enquiry
$query = "SELECT * FROM enquiries WHERE id = $id";
$result = mysqli_query($db, $query);
$enquiry = mysqli_fetch_assoc($result);

if (!$enquiry) {
    echo "<div style='padding: 40px; text-align: center; font-family: sans-serif;'><h2>Enquiry not found.</h2><a href='list.php'>Back to list</a></div>";
    exit;
}

// Mark status as 'Seen' if it was 'New'
if ($enquiry['status'] === 'New') {
    mysqli_query($db, "UPDATE enquiries SET status = 'Seen', updated_at = updated_at WHERE id = $id");
    $enquiry['status'] = 'Seen';
}

// Fetch all messages in this conversation chat (grouping by mobile number or matching enquiry_id)
$mobile = trim($enquiry['mobile'] ?? '');
if ($mobile !== '') {
    $mobile_condition = get_mobile_matching_sql($db, 'mobile', $mobile);
    $msg_query = "SELECT * FROM enquiry_messages WHERE enquiry_id = $id OR $mobile_condition ORDER BY created_at ASC";
} else {
    $msg_query = "SELECT * FROM enquiry_messages WHERE enquiry_id = $id ORDER BY created_at ASC";
}
$msg_result = mysqli_query($db, $msg_query);
$message_count = mysqli_num_rows($msg_result);

// Calculate step index for journey progress strip
$status = $enquiry['status'] ?? 'New';
$is_cancelled = (strtolower($status) === 'cancelled');
$step_index = 0; // 0 = New, 1 = Seen, 2 = Replied, 3 = Booked
if ($is_cancelled) {
    // Show where progress halted (if they had replies, show Replied (2), otherwise Seen (1))
    $step_index = ($message_count > 0) ? 2 : 1;
} else {
    if (strtolower($status) === 'seen') {
        $step_index = 1;
    } elseif (in_array(strtolower($status), ['replied', 'follow-up'])) {
        $step_index = 2;
    } elseif (in_array(strtolower($status), ['booked', 'converted'])) {
        $step_index = 3;
    }
}

// Date formatting helper for chat view
function format_chat_date($datetime) {
    $time = strtotime($datetime);
    $today = strtotime('today');
    $yesterday = strtotime('yesterday');
    
    if (date('Y-m-d', $time) === date('Y-m-d', $today)) {
        return 'Today';
    } elseif (date('Y-m-d', $time) === date('Y-m-d', $yesterday)) {
        return 'Yesterday';
    } else {
        return date('j F Y', $time);
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Enquiry Conversation | Travel CRM</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <script>if(localStorage.getItem("sidebar-locked")==="true")document.documentElement.classList.add("sidebar-pref-locked");</script>
    <script src="../../assets/js/sidebar.js" defer></script>
    <style>
        :root {
            --navy-deep: #0d283f;
            --gold-accent: #c9a961;
            --cream-bg: #f7f4ef;
            --sage-success: #4a7c66;
            --ink: #1e293b;
            --coral-soft: #e08e79;
        }

        /* Page Smooth Fade-In */
        body {
            animation: pageFadeIn 0.4s ease-out;
        }
        @keyframes pageFadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        /* Success Toast */
        .success-toast {
            position: fixed;
            bottom: 30px;
            left: 50%;
            transform: translateX(-50%) translateY(100px);
            background: var(--sage-success);
            color: white;
            padding: 12px 24px;
            border-radius: 30px;
            box-shadow: 0 10px 25px rgba(74, 124, 102, 0.3);
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 600;
            font-size: 13px;
            z-index: 9999;
            transition: transform 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275), opacity 0.3s;
            opacity: 0;
            pointer-events: none;
        }
        .success-toast.active {
            transform: translateX(-50%) translateY(0);
            opacity: 1;
        }
        .toast-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 20px;
            height: 20px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 50%;
            font-weight: bold;
        }

        /* Journey Progress Strip */
        .journey-progress-strip {
            position: relative;
            background: #faf8f5;
            border-bottom: 1px solid rgba(13, 40, 63, 0.08);
            padding: 12px 60px 28px 60px;
            display: flex;
            align-items: center;
            justify-content: center;
            height: 44px;
            box-sizing: border-box;
        }

        .journey-line {
            position: absolute;
            height: 2px;
            background: #e2e8f0;
            width: calc(100% - 120px);
            top: 21px;
            left: 60px;
            z-index: 1;
        }

        .journey-line-filled {
            position: absolute;
            height: 2px;
            background: var(--gold-accent);
            top: 21px;
            left: 60px;
            z-index: 2;
            transition: width 0.5s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .journey-steps {
            display: flex;
            justify-content: space-between;
            width: 100%;
            position: relative;
            z-index: 3;
        }

        .journey-step {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 6px;
            cursor: default;
        }

        .step-dot {
            width: 18px;
            height: 18px;
            border-radius: 50%;
            background: #ffffff;
            border: 2.5px solid #cbd5e1;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            transition: all 0.3s ease;
            box-sizing: border-box;
        }

        .journey-step.completed .step-dot {
            background: var(--gold-accent);
            border-color: var(--gold-accent);
        }

        .journey-step.current .step-dot {
            background: var(--navy-deep);
            border-color: var(--navy-deep);
            transform: scale(1.2);
            box-shadow: 0 0 0 4px rgba(13, 40, 63, 0.15);
        }

        .step-icon {
            font-size: 8px;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            transform: rotate(45deg);
            line-height: 1;
            margin-top: -1px;
        }

        .step-label {
            font-size: 9px;
            font-weight: 700;
            color: var(--text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            transition: color 0.3s;
            position: absolute;
            top: 24px;
            white-space: nowrap;
        }

        .journey-step.completed .step-label {
            color: var(--text-primary);
        }

        .journey-step.current .step-label {
            color: var(--navy-deep);
            font-weight: 800;
        }

        .journey-cancelled-badge {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            background: var(--coral-soft);
            color: white;
            font-size: 9px;
            font-weight: 700;
            text-transform: uppercase;
            padding: 2px 6px;
            border-radius: 4px;
            letter-spacing: 0.5px;
        }

        /* Journey Cancelled Banner styling */
        .journey-cancelled-banner {
            background: #fff5f5 !important;
            border-bottom: 1px solid rgba(224, 142, 121, 0.2) !important;
            padding: 10px 20px !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 8px !important;
            color: var(--coral-soft) !important;
            font-size: 11px !important;
            font-weight: 700 !important;
            text-transform: uppercase !important;
            letter-spacing: 0.5px !important;
            animation: bannerFadeIn 0.3s ease-out !important;
            box-sizing: border-box !important;
        }

        .cancelled-banner-icon {
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            width: 18px !important;
            height: 18px !important;
            background: var(--coral-soft) !important;
            color: #ffffff !important;
            border-radius: 50% !important;
            font-size: 10px !important;
            font-weight: bold !important;
            line-height: 1 !important;
        }

        @keyframes bannerFadeIn {
            from { opacity: 0; transform: translateY(-5px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Overrides for header border gradient, customer name typography, and avatar gradient */
        .messaging-header {
            border-bottom: 1px solid transparent !important;
            border-image: linear-gradient(to right, rgba(13, 40, 63, 0.15), transparent) 1 !important;
            background: #ffffff;
        }
        .messaging-customer-name {
            font-weight: 700 !important;
            letter-spacing: -0.3px !important;
            color: var(--navy-deep) !important;
        }
        .messaging-avatar {
            background: linear-gradient(135deg, var(--navy-deep), #1b4b70) !important;
            box-shadow: inset 0 2px 4px rgba(255,255,255,0.2), 0 4px 8px rgba(13, 40, 63, 0.15) !important;
        }

        /* Overrides for chat background, Vignette & Bubbles */
        .messaging-chat-area {
            background-color: var(--cream-bg) !important;
            background-image: radial-gradient(rgba(13, 40, 63, 0.02) 1.5px, transparent 0) !important;
            background-size: 20px 20px !important;
            position: relative;
        }
        .messaging-chat-area::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0; bottom: 0;
            background: radial-gradient(circle, transparent 40%, rgba(247,244,239,0.3) 100%);
            pointer-events: none;
            z-index: 1;
        }
        .chat-bubble {
            border-radius: 18px !important;
            padding: 12px 16px !important;
            box-shadow: 0 4px 15px rgba(13, 40, 63, 0.04) !important;
            animation: bubbleFadeIn 0.3s cubic-bezier(0.16, 1, 0.3, 1) forwards !important;
            z-index: 2;
        }
        .chat-bubble.outgoing {
            background: var(--navy-deep) !important;
            border-bottom-right-radius: 4px !important;
        }
        .chat-bubble.incoming {
            background: #ffffff !important;
            border-bottom-left-radius: 4px !important;
        }
        @keyframes bubbleFadeIn {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Overrides for status quick buttons, badges and add booking button */
        .status-tab-btn {
            border-radius: 20px !important;
            padding: 6px 14px !important;
            font-size: 11px !important;
            border-color: rgba(13, 40, 63, 0.15) !important;
            background: #ffffff !important;
            color: var(--text-secondary) !important;
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1) !important;
        }
        .status-tab-btn:hover {
            background: #fdfbf7 !important;
            border-color: var(--gold-accent) !important;
            color: var(--navy-deep) !important;
        }
        .status-tab-btn.follow-up.active {
            background: #fef9c3 !important;
            color: #854d0e !important;
            border-color: #fef08a !important;
            box-shadow: 0 2px 6px rgba(133, 77, 14, 0.1) !important;
        }
        .status-tab-btn.cancelled.active {
            background: var(--coral-soft) !important;
            color: #ffffff !important;
            border-color: var(--coral-soft) !important;
            box-shadow: 0 2px 6px rgba(224, 142, 121, 0.2) !important;
        }
        .status-tab-btn:active {
            transform: scale(0.95) !important;
        }
        
        .badge {
            border-radius: 20px !important;
            padding: 5px 12px !important;
            font-size: 10px !important;
            text-transform: uppercase !important;
            letter-spacing: 0.5px !important;
            font-weight: 700 !important;
        }
        .badge.new {
            background-color: #fef3c7 !important;
            color: #b45309 !important;
        }
        .badge.seen {
            background-color: #e0f2fe !important;
            color: #0369a1 !important;
        }
        .badge.replied {
            background-color: #dcfce7 !important;
            color: var(--sage-success) !important;
        }
        .badge.follow-up {
            background-color: #f3e8ff !important;
            color: #6b21a8 !important;
        }
        .badge.converted {
            background-color: #dcfce7 !important;
            color: var(--sage-success) !important;
        }
        .badge.cancelled {
            background-color: #fee2e2 !important;
            color: #b91c1c !important;
        }
        .badge.booked {
            background-color: var(--status-booked-bg) !important;
            color: var(--status-booked-text) !important;
        }

        .dashboard-title-row .btn[style*="background: #10b981"] {
            background: linear-gradient(135deg, var(--gold-accent), #b39350) !important;
            box-shadow: 0 4px 10px rgba(201, 169, 97, 0.2) !important;
            font-weight: 600 !important;
            transition: all 0.2s !important;
        }
        .dashboard-title-row .btn[style*="background: #10b981"]:hover {
            transform: translateY(-1px) !important;
            box-shadow: 0 6px 14px rgba(201, 169, 97, 0.3) !important;
        }

        /* Send button gradient and glow */
        .send-circle-btn {
            background: linear-gradient(135deg, var(--navy-deep), #061524) !important;
            transition: all 0.2s cubic-bezier(0.175, 0.885, 0.32, 1.275) !important;
            border: none !important;
            box-shadow: 0 4px 10px rgba(13, 40, 63, 0.15) !important;
        }
        .send-circle-btn:hover {
            background: linear-gradient(135deg, #071929, #02070d) !important;
            box-shadow: 0 6px 14px rgba(13, 40, 63, 0.25) !important;
        }
        .send-circle-btn:active {
            transform: scale(0.88) !important;
        }

        /* Media attachment overrides */
        .bubble-attachment-card {
            border: 1px solid rgba(13, 40, 63, 0.08) !important;
            background: rgba(247, 244, 239, 0.8) !important;
            border-radius: 12px !important;
        }
        .outgoing .bubble-attachment-card {
            border: 1px solid rgba(255, 255, 255, 0.1) !important;
            background: rgba(255, 255, 255, 0.1) !important;
        }

        /* Accessibility: Reduced motion settings */
        @media (prefers-reduced-motion: reduce) {
            body {
                animation: none !important;
            }
            .chat-bubble {
                animation: none !important;
                opacity: 1 !important;
                transform: none !important;
            }
            .journey-line-filled {
                transition: none !important;
            }
            .status-tab-btn, .send-circle-btn {
                transition: none !important;
            }
            .send-circle-btn:active, .status-tab-btn:active {
                transform: none !important;
            }
        }

        /* Lightbox Overlay */
        .lightbox-overlay {
            display: none;
            position: fixed;
            z-index: 9999;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(13, 40, 63, 0.9); /* matching dark blue AIXam theme */
            justify-content: center;
            align-items: center;
            opacity: 0;
            transition: opacity 0.3s ease;
        }
        
        .lightbox-overlay.active {
            display: flex;
            opacity: 1;
        }

        .lightbox-content {
            max-width: 90%;
            max-height: 90%;
            border-radius: 8px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.3);
            transform: scale(0.9);
            transition: transform 0.3s ease;
        }

        .lightbox-overlay.active .lightbox-content {
            transform: scale(1);
        }
        
        .lightbox-close {
            position: absolute;
            top: 20px;
            right: 30px;
            color: #ffffff;
            font-size: 40px;
            font-weight: bold;
            cursor: pointer;
            user-select: none;
        }

        /* ── MESSAGING APP CONTAINER ── */
        .messaging-app-container {
            display: flex;
            flex-direction: column;
            background: #ffffff;
            border-radius: 12px;
            border: 1px solid var(--border-dark);
            box-shadow: var(--shadow-md);
            overflow: hidden;
            max-width: 800px;
            margin: 0 auto;
            height: 600px;
            position: relative;
        }

        /* Header Bar */
        .messaging-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 20px;
            background: #ffffff;
            border-bottom: 1px solid var(--border-dark);
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .messaging-header-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .messaging-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #0d283f;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 14px;
            box-shadow: 0 2px 4px rgba(13, 40, 63, 0.15);
        }

        .messaging-header-text {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .messaging-header-name-row {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .messaging-customer-name {
            font-size: 14px;
            font-weight: 700;
            color: var(--text-primary);
        }

        .source-icon {
            font-size: 12px;
            line-height: 1;
        }

        .source-icon.whatsapp {
            color: #25d366;
        }

        .source-icon.email {
            color: #3b82f6;
        }

        .messaging-customer-phone {
            font-size: 11px;
            color: var(--text-secondary);
        }

        .messaging-header-actions {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        /* Chat Area Background */
        .messaging-chat-area {
            flex: 1;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 8px;
            padding: 20px;
            background-color: #efeae2; /* classic WhatsApp warm-gray background */
            background-image: radial-gradient(rgba(0,0,0,0.03) 1px, transparent 0);
            background-size: 24px 24px;
            position: relative;
        }

        /* Date Separator Pill */
        .date-separator {
            align-self: center;
            background: rgba(225, 230, 235, 0.9);
            color: #54656f;
            font-size: 10px;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 8px;
            margin: 12px 0 6px 0;
            box-shadow: 0 1px 2px rgba(0,0,0,0.05);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Bubble Base Styles */
        .chat-bubble {
            max-width: 65%;
            padding: 8px 12px;
            border-radius: 10px;
            font-size: 13px;
            line-height: 1.45;
            position: relative;
            box-shadow: 0 1.5px 3px rgba(0,0,0,0.08);
            word-wrap: break-word;
            animation: bubbleFadeIn 0.2s ease-out forwards;
            opacity: 0;
            transform: translateY(6px);
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        @keyframes bubbleFadeIn {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Consecutive spacing */
        .bubble-gap-same {
            margin-top: -4px; /* Group same sender closer */
        }

        .bubble-gap-diff {
            margin-top: 10px; /* Gap for sender switches */
        }

        /* Left-aligned (Incoming) Bubble */
        .chat-bubble.incoming {
            align-self: flex-start;
            background: #ffffff;
            color: #111b21;
            border-top-left-radius: 0; /* pointer tail */
        }

        .chat-bubble.incoming::before {
            content: "";
            position: absolute;
            top: 0;
            left: -8px;
            width: 0;
            height: 0;
            border-top: 8px solid #ffffff;
            border-left: 8px solid transparent;
        }

        /* Right-aligned (Outgoing) Bubble */
        .chat-bubble.outgoing {
            align-self: flex-end;
            background: #0d283f; /* CRM's accent dark blue */
            color: #ffffff;
            border-top-right-radius: 0; /* pointer tail */
        }

        .chat-bubble.outgoing::before {
            content: "";
            position: absolute;
            top: 0;
            right: -8px;
            width: 0;
            height: 0;
            border-top: 8px solid #0d283f;
            border-right: 8px solid transparent;
        }

        /* Sent By Staff Indicator */
        .bubble-staff-name {
            font-size: 9px;
            font-weight: 700;
            color: #bae6fd;
            margin-bottom: 2px;
        }

        /* Bubble Image */
        .bubble-media-img {
            max-width: 100%;
            max-height: 200px;
            object-fit: cover;
            border-radius: 6px;
            cursor: pointer;
            display: block;
        }

        .bubble-media-img:hover {
            opacity: 0.95;
        }

        /* Meta Row inside bubble */
        .bubble-meta {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 4px;
            align-self: flex-end;
            margin-top: 2px;
            font-size: 9px;
            user-select: none;
        }

        .incoming .bubble-meta {
            color: #667781;
        }

        .outgoing .bubble-meta {
            color: rgba(255, 255, 255, 0.7);
        }

        .bubble-checkmarks {
            color: #53bdeb; /* light blue double checks */
            font-weight: 700;
            font-size: 11px;
            line-height: 1;
        }

        /* Reply Input Bar */
        .messaging-input-bar {
            padding: 10px 16px;
            background: #f0f2f5;
            border-top: 1px solid var(--border-dark);
            display: flex;
            align-items: center;
        }

        .messaging-input-bar textarea {
            flex: 1;
            min-height: 20px;
            max-height: 90px;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 20px;
            padding: 8px 16px;
            font-size: 13px;
            font-family: inherit;
            color: var(--text-primary);
            resize: none;
            outline: none;
            box-shadow: inset 0 1px 2px rgba(0,0,0,0.05);
            transition: border-color 0.15s;
        }

        .messaging-input-bar textarea:focus {
            border-color: #0d283f;
        }

        .send-circle-btn {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: #0d283f;
            color: #ffffff;
            border: none;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            flex-shrink: 0;
            margin-left: 10px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            transition: background-color 0.15s, transform 0.1s;
        }

        .send-circle-btn:hover {
            background: #081a2b;
        }

        .send-circle-btn:active {
            transform: scale(0.95);
        }

        /* Quick Status Tabs */
        .status-quick-tabs {
            display: flex;
            gap: 6px;
        }

        .status-tab-btn {
            font-size: 11px;
            font-weight: 600;
            border: 1px solid var(--border-dark);
            padding: 6px 12px;
            border-radius: 16px;
            cursor: pointer;
            background: #ffffff;
            color: var(--text-secondary);
            transition: all 0.2s ease;
            outline: none;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .status-tab-btn:hover {
            background: #f1f5f9;
            color: var(--text-primary);
        }

        /* Follow-up Active State */
        .status-tab-btn.follow-up.active {
            background: #fef9c3;
            color: #854d0e;
            border-color: #fef08a;
            box-shadow: 0 1px 3px rgba(133, 77, 14, 0.1);
        }

        /* Cancelled Active State */
        .status-tab-btn.cancelled.active {
            background: #fee2e2;
            color: #991b1b;
            border-color: #fecaca;
            box-shadow: 0 1px 3px rgba(153, 27, 27, 0.1);
        }

        /* Attachment Card inside chat bubble */
        .bubble-attachment-card {
            display: flex;
            align-items: center;
            background: rgba(0, 0, 0, 0.05);
            border-radius: 8px;
            padding: 8px 12px;
            gap: 12px;
            margin-bottom: 4px;
            min-width: 200px;
            max-width: 100%;
        }

        .outgoing .bubble-attachment-card {
            background: rgba(255, 255, 255, 0.15);
        }

        .attachment-icon-wrapper {
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .attachment-info {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .attachment-name {
            font-size: 12.5px;
            font-weight: 600;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .incoming .attachment-name {
            color: var(--text-primary);
        }

        .outgoing .attachment-name {
            color: #ffffff;
        }

        .attachment-size {
            font-size: 10px;
        }

        .incoming .attachment-size {
            color: var(--text-secondary);
        }

        .outgoing .attachment-size {
            color: rgba(255, 255, 255, 0.7);
        }

        .attachment-download-btn {
            background: none;
            border: none;
            cursor: pointer;
            padding: 4px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background-color 0.15s;
            text-decoration: none;
        }

        .incoming .attachment-download-btn {
            color: var(--text-primary);
        }

        .incoming .attachment-download-btn:hover {
            background: rgba(0, 0, 0, 0.08);
        }

        .outgoing .attachment-download-btn {
            color: #ffffff;
        }

        .outgoing .attachment-download-btn:hover {
            background: rgba(255, 255, 255, 0.2);
        }

        /* Input bar attachment styling */
        .attachment-btn {
            background: none;
            border: none;
            cursor: pointer;
            padding: 8px;
            color: #64748b;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            transition: background-color 0.15s, color 0.15s;
            margin-right: 6px;
            align-self: center;
        }

        .attachment-btn:hover {
            background: #e2e8f0;
            color: #0d283f;
        }

        /* File Preview Chip above input bar */
        .input-preview-bar {
            display: none;
            align-items: center;
            background: #e2e8f0;
            padding: 8px 16px;
            border-top: 1px solid var(--border-dark);
            gap: 10px;
            font-size: 12px;
            color: var(--text-primary);
        }

        .preview-chip {
            display: flex;
            align-items: center;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            padding: 4px 10px;
            border-radius: 12px;
            gap: 6px;
            max-width: 250px;
        }

        .preview-name {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            font-weight: 600;
        }

        .preview-remove {
            color: #ef4444;
            cursor: pointer;
            font-weight: 700;
            display: flex;
            align-items: center;
            font-size: 14px;
            line-height: 1;
        }

        .preview-remove:hover {
            color: #b91c1c;
        }
    </style>
</head>
<body>

<div class="sidebar">
    <h2 class="logo">✈ Travel CRM</h2>
    <a href="../dashboard.php">Dashboard</a>
    <a href="../../users/list.php">Users</a>
    <a href="../bookings/list.php">Bookings</a>
    <a href="../bookings/add.php">Add Booking</a>
    <a href="../bookings/reports.php">Reports</a>
    <a href="../customers/list.php">Customers</a>
    <a href="list.php" class="active">Enquiry</a>
    <a href="../tasks/index.php">Tasks</a>
    <a href="../admin/activity.php">Activity</a>
    <a href="../../login.php" class="logout">Logout</a>
</div>

<div class="main">
    <div class="header">
        <div style="flex: 1;"></div>
        <span class="notify">🔔</span>
        <a href="../profile/index.php" class="profile-widget">
            <span>👤 Profile</span>
        </a>
    </div>

    <!-- Sticky Dashboard Title Action Row -->
    <div class="dashboard-title-row">
        <div>
            <h1 style="margin: 0; font-size: 20px; color: var(--text-primary);">
                <?php echo htmlspecialchars($enquiry["customer_name"]); ?>
            </h1>
        </div>
        <div class="time-btns" style="display: flex; gap: 8px;">
            <?php if (($enquiry['status'] ?? '') !== 'Booked'): ?>
                <a href="add_booking.php?customer_name=<?php echo urlencode($enquiry['customer_name']); ?>&mobile=<?php echo urlencode($enquiry['mobile']); ?>&email=<?php echo urlencode($enquiry['email']); ?>&enquiry_id=<?php echo $enquiry['id']; ?>" class="btn" style="background: #10b981; border: none; color: white;">+ Add Booking</a>
            <?php endif; ?>
            <a href="list.php" class="btn btn-secondary">Back to List</a>
        </div>
    </div>
    
    <hr style="margin-bottom: 20px; border-color: var(--border-dark);">

    <?php if (isset($_GET['booking_added']) && $_GET['booking_added'] == 1): ?>
        <div style="max-width: 800px; margin: 0 auto 20px auto; padding: 12px 20px; border-radius: 12px; font-weight: 600; background: #dcfce7; color: #166534; border: 1px solid #bbf7d0;">
            Booking added successfully!
        </div>
    <?php endif; ?>

    <!-- ── MESSAGING APP VIEW ── -->
    <div class="messaging-app-container">
        <!-- Header Bar -->
        <div class="messaging-header">
            <div class="messaging-header-info">
                <!-- Circular Avatar -->
                <div class="messaging-avatar">
                    <?php 
                    $initials = '';
                    if (!empty($enquiry['customer_name'])) {
                        $parts = explode(' ', $enquiry['customer_name']);
                        $initials = strtoupper(substr($parts[0], 0, 1));
                        if (count($parts) > 1) {
                            $initials .= strtoupper(substr($parts[1], 0, 1));
                        }
                    }
                    echo htmlspecialchars($initials ?: 'U');
                    ?>
                </div>
                <!-- Customer Details -->
                <div class="messaging-header-text">
                    <div class="messaging-header-name-row">
                        <span class="messaging-customer-name"><?php echo htmlspecialchars($enquiry["customer_name"]); ?></span>
                        <?php if (strtolower($enquiry['source'] ?? '') === 'whatsapp'): ?>
                            <span class="source-icon whatsapp" title="WhatsApp">💬</span>
                        <?php elseif (strtolower($enquiry['source'] ?? '') === 'email'): ?>
                            <span class="source-icon email" title="Email">✉</span>
                        <?php else: ?>
                            <span class="source-icon direct" title="Direct">👤</span>
                        <?php endif; ?>
                    </div>
                    <span class="messaging-customer-phone"><?php echo htmlspecialchars($enquiry["mobile"] ?: 'No Mobile'); ?></span>
                </div>
            </div>

            <!-- Header Actions / Status Badge Inline -->
            <div class="messaging-header-actions" style="display: flex; align-items: center; gap: 10px;">
                <div class="status-quick-tabs">
                    <button onclick="updateChatStatus(<?php echo $enquiry['id']; ?>, 'Follow-up')" class="status-tab-btn follow-up <?php echo (strtolower($enquiry['status'] ?? '') === 'follow-up') ? 'active' : ''; ?>" title="Mark as Follow-up">
                        📌 Follow-up
                    </button>
                    <button onclick="updateChatStatus(<?php echo $enquiry['id']; ?>, 'Cancelled')" class="status-tab-btn cancelled <?php echo (strtolower($enquiry['status'] ?? '') === 'cancelled') ? 'active' : ''; ?>" title="Mark as Cancelled">
                        ✕ Cancel
                    </button>
                </div>
                <span id="chat_status_badge" class="badge <?php echo strtolower($enquiry['status'] ?: 'new'); ?>">
                    <?php echo htmlspecialchars($enquiry['status'] ?: 'New'); ?>
                </span>
            </div>
        </div>

        <!-- Journey Progress Strip or Cancel Banner -->
        <div id="journeyProgressContainer">
            <?php if (!$is_cancelled): ?>
                <div class="journey-progress-strip">
                    <div class="journey-line"></div>
                    <div class="journey-line-filled" style="width: calc((100% - 120px) * <?php echo $step_index / 3; ?>);"></div>
                    <div class="journey-steps">
                        <div class="journey-step <?php echo $step_index >= 0 ? 'completed' : ''; ?> <?php echo $step_index === 0 ? 'current' : ''; ?>">
                            <div class="step-dot">
                                <?php if ($step_index === 0): ?><span class="step-icon">✈</span><?php endif; ?>
                            </div>
                            <span class="step-label">New</span>
                        </div>
                        <div class="journey-step <?php echo $step_index >= 1 ? 'completed' : ''; ?> <?php echo $step_index === 1 ? 'current' : ''; ?>">
                            <div class="step-dot">
                                <?php if ($step_index === 1): ?><span class="step-icon">✈</span><?php endif; ?>
                            </div>
                            <span class="step-label">Seen</span>
                        </div>
                        <div class="journey-step <?php echo $step_index >= 2 ? 'completed' : ''; ?> <?php echo $step_index === 2 ? 'current' : ''; ?>">
                            <div class="step-dot">
                                <?php if ($step_index === 2): ?><span class="step-icon">✈</span><?php endif; ?>
                            </div>
                            <span class="step-label">Replied</span>
                        </div>
                        <div class="journey-step <?php echo $step_index >= 3 ? 'completed' : ''; ?> <?php echo $step_index === 3 ? 'current' : ''; ?>">
                            <div class="step-dot">
                                <?php if ($step_index === 3): ?><span class="step-icon">✈</span><?php endif; ?>
                            </div>
                            <span class="step-label">Booked</span>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="journey-cancelled-banner">
                    <span class="cancelled-banner-icon">✕</span>
                    <span class="cancelled-banner-text">This enquiry has been cancelled</span>
                </div>
            <?php endif; ?>
        </div>

        <!-- Chat Scroll Area -->
        <div id="chatContainer" class="messaging-chat-area">
            <?php if (mysqli_num_rows($msg_result) > 0): ?>
                <?php 
                $last_date = null;
                $last_direction = null;
                ?>
                <?php while ($msg = mysqli_fetch_assoc($msg_result)): ?>
                    <?php 
                    // Render date separator if the message date changed
                    $msg_date = date('Y-m-d', strtotime($msg['created_at']));
                    if ($msg_date !== $last_date) {
                        $formatted_date = format_chat_date($msg['created_at']);
                        echo '<div class="date-separator">' . htmlspecialchars($formatted_date) . '</div>';
                        $last_date = $msg_date;
                    }

                    $is_incoming = ($msg['direction'] === 'incoming');
                    $bubble_class = $is_incoming ? 'incoming' : 'outgoing';
                    $is_same_sender = ($msg['direction'] === $last_direction);
                    $gap_class = $is_same_sender ? 'bubble-gap-same' : 'bubble-gap-diff';
                    $last_direction = $msg['direction'];
                    ?>
                    <!-- Message Bubble -->
                    <div class="chat-bubble <?php echo $bubble_class; ?> <?php echo $gap_class; ?>" data-msg-id="<?php echo $msg['id']; ?>" data-msg-date="<?php echo date('Y-m-d', strtotime($msg['created_at'])); ?>" data-msg-direction="<?php echo $msg['direction']; ?>">
                        <?php if (!$is_incoming && !empty($msg['sent_by'])): ?>
                            <span class="bubble-staff-name"><?php echo htmlspecialchars($msg['sent_by']); ?></span>
                        <?php endif; ?>
                        
                        <?php 
                        $media_type = $msg['media_type'] ?? 'none';
                        if ($media_type === 'none' && !empty($msg['media_path'])) {
                            $media_type = 'image'; // fallback
                        }
                        ?>
                        
                        <?php if ($media_type === 'image'): ?>
                            <img src="../../<?php echo htmlspecialchars($msg['media_path']); ?>" 
                                 class="bubble-media-img" 
                                 onclick="openLightbox(this.src)" />
                        <?php elseif ($media_type === 'document'): ?>
                            <div class="bubble-attachment-card">
                                <div class="attachment-icon-wrapper">
                                    <svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor" style="color: #ef4444;">
                                        <path d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-9 14H8v-2h2v2zm3-4h-3v-2h3v2zm3-4H8V7h8v2z"/>
                                    </svg>
                                </div>
                                <div class="attachment-info">
                                    <span class="attachment-name" title="<?php echo htmlspecialchars($msg['original_filename']); ?>">
                                        <?php echo htmlspecialchars($msg['original_filename'] ?: 'document.pdf'); ?>
                                    </span>
                                    <span class="attachment-size">PDF Document</span>
                                </div>
                                <a href="../../<?php echo htmlspecialchars($msg['media_path']); ?>" download="<?php echo htmlspecialchars($msg['original_filename'] ?: 'document.pdf'); ?>" class="attachment-download-btn" title="Download">
                                    <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor">
                                        <path d="M19.35 10.04C18.67 6.59 15.64 4 12 4 9.11 4 6.6 5.64 5.35 8.04 2.34 8.36 0 10.91 0 14c0 3.31 2.69 6 6 6h13c2.76 0 5-2.24 5-5 0-2.64-2.05-4.78-4.65-4.96zM17 13l-5 5-5-5h3V9h4v4h3z"/>
                                    </svg>
                                </a>
                            </div>
                        <?php endif; ?>
                        
                        <?php 
                        $is_image_placeholder = ($media_type === 'image' && $msg['message_text'] === '[Image]');
                        $is_doc_placeholder = ($media_type === 'document' && strpos($msg['message_text'], '[Document:') === 0);
                        if (!$is_image_placeholder && !$is_doc_placeholder && !empty($msg['message_text'])): 
                        ?>
                            <p style="margin: 0; white-space: pre-wrap;"><?php echo htmlspecialchars($msg['message_text']); ?></p>
                        <?php endif; ?>
                        
                        <div class="bubble-meta">
                            <span><?php echo date('g:i A', strtotime($msg['created_at'])); ?></span>
                            <?php if (!$is_incoming): ?>
                                <span class="bubble-checkmarks">✓✓</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <!-- Fallback: show description if messages are empty (old entries) -->
                <div class="chat-bubble incoming bubble-gap-diff">
                    <p style="margin: 0; white-space: pre-wrap;"><?php echo htmlspecialchars($enquiry['description'] ?: 'No messages yet'); ?></p>
                    <div class="bubble-meta">
                        <span><?php echo date('g:i A', strtotime($enquiry['created_at'])); ?></span>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- File attachment preview bar -->
        <div id="inputPreviewBar" class="input-preview-bar">
            <span style="color: var(--text-secondary);">Attachment:</span>
            <div class="preview-chip">
                <span id="previewFilename" class="preview-name">file.pdf</span>
                <span onclick="clearSelectedFile()" class="preview-remove" title="Remove">&times;</span>
            </div>
        </div>

        <!-- Reply Input Bar at the Bottom -->
        <?php if (!empty($enquiry['mobile'])): ?>
            <div class="messaging-input-bar">
                <form id="chatReplyForm" onsubmit="submitChatReply(event)" style="display: flex; width: 100%; gap: 0; align-items: flex-end;" enctype="multipart/form-data">
                    <input type="hidden" name="enquiry_id" value="<?php echo $enquiry['id']; ?>">
                    <input type="file" id="attachmentFile" name="attachment_file" accept="image/*, application/pdf" style="display: none;" onchange="handleFileSelected(this)">
                    
                    <button type="button" class="attachment-btn" onclick="document.getElementById('attachmentFile').click()" title="Attach file">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor">
                            <path d="M16.5 6v11.5c0 2.21-1.79 4-4 4s-4-1.79-4-4V5c0-3.87 3.13-7 7-7s7 3.13 7 7v9.5c0 1.38-1.12 2.5-2.5 2.5s-2.5-1.12-2.5-2.5V6H13v8.5c0 .55.45 1 1 1s1-.45 1-1V6c0-2.48-2.02-4.5-4.5-4.5S6 3.52 6 6v11.5c0 3.04 2.46 5.5 5.5 5.5s5.5-2.46 5.5-5.5V6h-1.5z"/>
                        </svg>
                    </button>
                    
                    <textarea id="replyMessageText" name="reply_message" placeholder="Type a message..." required rows="1" onkeydown="handleInputKeydown(event)"></textarea>
                    
                    <button type="submit" id="btnSendReply" class="send-circle-btn" title="Send message">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor">
                            <path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/>
                        </svg>
                    </button>
                </form>
            </div>
            <!-- Reply Error Container -->
            <div id="replyErrorMessage" style="display: none; padding: 8px 16px; background: #fee2e2; border-top: 1px solid #fecaca; color: #991b1b; font-size: 11px; font-weight: 600;"></div>
        <?php endif; ?>
    </div>
</div>

<script>
window.onload = function() {
    const chatContainer = document.getElementById('chatContainer');
    if (chatContainer) {
        chatContainer.scrollTop = chatContainer.scrollHeight;
    }

    // Auto-expanding textarea height on typing
    const tx = document.getElementById('replyMessageText');
    if (tx) {
        tx.addEventListener('input', function() {
            this.style.height = 'auto';
            this.style.height = (this.scrollHeight) + 'px';
        });
    }

    startPolling();
};

function handleInputKeydown(event) {
    if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        const btn = document.getElementById('btnSendReply');
        if (btn) {
            btn.click();
        }
    }
}

function handleFileSelected(input) {
    const previewBar = document.getElementById('inputPreviewBar');
    const previewFilename = document.getElementById('previewFilename');
    const messageInput = document.getElementById('replyMessageText');

    if (input.files && input.files[0]) {
        const file = input.files[0];
        previewFilename.textContent = file.name;
        previewBar.style.display = 'flex';
        
        // Remove required attribute from textarea so caption is optional
        messageInput.removeAttribute('required');
        messageInput.placeholder = 'Add a caption...';
    } else {
        clearSelectedFile();
    }
}

function clearSelectedFile() {
    const fileInput = document.getElementById('attachmentFile');
    const previewBar = document.getElementById('inputPreviewBar');
    const messageInput = document.getElementById('replyMessageText');

    if (fileInput) {
        fileInput.value = '';
    }
    previewBar.style.display = 'none';
    
    // Restore required attribute and original placeholder
    messageInput.setAttribute('required', 'required');
    messageInput.placeholder = 'Type a message...';
}

function submitChatReply(event) {
    event.preventDefault();
    const messageInput = document.getElementById('replyMessageText');
    const message = messageInput.value.trim();
    const errorEl = document.getElementById('replyErrorMessage');
    const sendBtn = document.getElementById('btnSendReply');
    
    const fileInput = document.getElementById('attachmentFile');
    const hasFile = fileInput && fileInput.files && fileInput.files.length > 0;

    if (!message && !hasFile) return;

    errorEl.style.display = 'none';
    sendBtn.disabled = true;
    const origContent = sendBtn.innerHTML;
    sendBtn.textContent = 'Sending...';

    const formData = new FormData(document.getElementById('chatReplyForm'));

    fetch('send_reply.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        sendBtn.disabled = false;
        sendBtn.innerHTML = origContent;
        if (data.success) {
            messageInput.value = '';
            clearSelectedFile();
            
            // Append reply message
            if (data.data) {
                appendMessageBubble(data.data);
            }
            
            // Auto-scroll to bottom
            const chatContainer = document.getElementById('chatContainer');
            if (chatContainer) {
                scrollToBottomSmooth(chatContainer);
            }
            
            // Update progress strip to 'Replied'
            updateJourneyProgressUI('Replied');
            
            // Update status badge to 'Replied'
            const statusBadge = document.getElementById('chat_status_badge');
            if (statusBadge) {
                statusBadge.textContent = 'Replied';
                statusBadge.className = 'badge replied';
            }

            // Remove active state from quick status tabs
            const followUpBtn = document.querySelector('.status-tab-btn.follow-up');
            const cancelledBtn = document.querySelector('.status-tab-btn.cancelled');
            if (followUpBtn) followUpBtn.classList.remove('active');
            if (cancelledBtn) cancelledBtn.classList.remove('active');

            showSuccessToast('Reply sent successfully!');
            setTimeout(() => {
                const toast = document.getElementById('successToast');
                if (toast) toast.classList.remove('active');
            }, 2000);
        } else {
            errorEl.textContent = data.message;
            errorEl.style.display = 'block';
        }
    })
    .catch(err => {
        sendBtn.disabled = false;
        sendBtn.innerHTML = origContent;
        errorEl.textContent = 'Failed to connect to server.';
        errorEl.style.display = 'block';
    });
}

function showSuccessToast(message) {
    const toast = document.getElementById('successToast');
    const msgEl = document.getElementById('toastMessage');
    if (toast && msgEl) {
        msgEl.textContent = message;
        toast.classList.add('active');
    }
}

function updateChatStatus(id, status) {
    const formData = new FormData();
    formData.append('id', id);
    formData.append('status', status);

    fetch('ajax_update_status.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            // Update badge UI
            const statusBadge = document.getElementById('chat_status_badge');
            if (statusBadge) {
                statusBadge.textContent = status;
                statusBadge.className = 'badge ' + status.toLowerCase();
            }

            // Update button states
            const followUpBtn = document.querySelector('.status-tab-btn.follow-up');
            const cancelledBtn = document.querySelector('.status-tab-btn.cancelled');
            if (followUpBtn) {
                if (status.toLowerCase() === 'follow-up') {
                    followUpBtn.classList.add('active');
                } else {
                    followUpBtn.classList.remove('active');
                }
            }
            if (cancelledBtn) {
                if (status.toLowerCase() === 'cancelled') {
                    cancelledBtn.classList.add('active');
                } else {
                    cancelledBtn.classList.remove('active');
                }
            }

            // Update progress strip UI dynamically
            updateJourneyProgressUI(status);

            showSuccessToast('Status updated to ' + status + '!');
            setTimeout(() => {
                const toast = document.getElementById('successToast');
                if (toast) toast.classList.remove('active');
            }, 2000);
        } else {
            alert('Error updating status: ' + data.message);
        }
    })
    .catch(err => {
        console.error(err);
        alert('Failed to connect to CRM server.');
    });
}

// ── REAL-TIME POLLING & DOM UTILS ──

function getLastMessageId() {
    const chatContainer = document.getElementById('chatContainer');
    if (!chatContainer) return 0;
    const bubbles = chatContainer.querySelectorAll('.chat-bubble');
    if (bubbles.length === 0) return 0;
    const lastBubble = bubbles[bubbles.length - 1];
    return parseInt(lastBubble.getAttribute('data-msg-id') || 0);
}

function isScrolledNearBottom(el, threshold = 100) {
    return (el.scrollHeight - el.scrollTop - el.clientHeight) <= threshold;
}

function scrollToBottomSmooth(el) {
    el.scrollTo({ top: el.scrollHeight, behavior: 'smooth' });
}

function escapeHTML(str) {
    if (!str) return '';
    return str.replace(/[&<>'"]/g, 
        tag => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[tag] || tag)
    );
}

function formatChatTimeStr(datetime) {
    const t = datetime.split(' ')[1];
    const hours = parseInt(t.split(':')[0]);
    const minutes = t.split(':')[1];
    const ampm = hours >= 12 ? 'PM' : 'AM';
    const displayHours = hours % 12 || 12;
    return `${displayHours}:${minutes} ${ampm}`;
}

function formatChatDateStr(datetime) {
    const dateStr = datetime.split(' ')[0];
    const d = new Date(dateStr);
    const today = new Date();
    const yesterday = new Date();
    yesterday.setDate(today.getDate() - 1);

    const todayStr = today.toISOString().split('T')[0];
    const yesterdayStr = yesterday.toISOString().split('T')[0];

    if (dateStr === todayStr) {
        return 'Today';
    } else if (dateStr === yesterdayStr) {
        return 'Yesterday';
    } else {
        const options = { day: 'numeric', month: 'long', year: 'numeric' };
        return d.toLocaleDateString('en-US', options);
    }
}

function appendMessageBubble(msg) {
    const chatContainer = document.getElementById('chatContainer');
    if (!chatContainer) return;

    // Deduplicate
    if (chatContainer.querySelector(`[data-msg-id="${msg.id}"]`)) {
        return;
    }

    const isIncoming = (msg.direction === 'incoming');
    const bubbleClass = isIncoming ? 'incoming' : 'outgoing';
    
    const bubbles = chatContainer.querySelectorAll('.chat-bubble');
    let lastBubble = bubbles[bubbles.length - 1];
    let gapClass = 'bubble-gap-diff';
    let lastDirection = null;
    let lastDateStr = null;

    if (lastBubble) {
        lastDirection = lastBubble.getAttribute('data-msg-direction');
        lastDateStr = lastBubble.getAttribute('data-msg-date');
    }

    if (lastDirection === msg.direction) {
        gapClass = 'bubble-gap-same';
    }

    // Date Separator Check
    const msgDateStr = msg.created_at.split(' ')[0];
    if (lastDateStr && lastDateStr !== msgDateStr) {
        const dateSeparator = document.createElement('div');
        dateSeparator.className = 'date-separator';
        dateSeparator.textContent = formatChatDateStr(msg.created_at);
        chatContainer.appendChild(dateSeparator);
    }

    // Create bubble
    const bubbleDiv = document.createElement('div');
    bubbleDiv.className = `chat-bubble ${bubbleClass} ${gapClass}`;
    bubbleDiv.setAttribute('data-msg-id', msg.id);
    bubbleDiv.setAttribute('data-msg-date', msgDateStr);
    bubbleDiv.setAttribute('data-msg-direction', msg.direction);

    let htmlContent = '';

    if (!isIncoming && msg.sent_by) {
        htmlContent += `<span class="bubble-staff-name">${escapeHTML(msg.sent_by)}</span>`;
    }

    const mediaType = msg.media_type || 'none';
    if (mediaType === 'image') {
        htmlContent += `<img src="../../${escapeHTML(msg.media_path)}" class="bubble-media-img" onclick="openLightbox(this.src)" />`;
    } else if (mediaType === 'document') {
        htmlContent += `
            <div class="bubble-attachment-card">
                <div class="attachment-icon-wrapper">
                    <svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor" style="color: #ef4444;">
                        <path d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-9 14H8v-2h2v2zm3-4h-3v-2h3v2zm3-4H8V7h8v2z"/>
                    </svg>
                </div>
                <div class="attachment-info">
                    <span class="attachment-name" title="${escapeHTML(msg.original_filename)}">
                        ${escapeHTML(msg.original_filename || 'document.pdf')}
                    </span>
                    <span class="attachment-size">PDF Document</span>
                </div>
                <a href="../../${escapeHTML(msg.media_path)}" download="${escapeHTML(msg.original_filename || 'document.pdf')}" class="attachment-download-btn" title="Download">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor">
                        <path d="M19.35 10.04C18.67 6.59 15.64 4 12 4 9.11 4 6.6 5.64 5.35 8.04 2.34 8.36 0 10.91 0 14c0 3.31 2.69 6 6 6h13c2.76 0 5-2.24 5-5 0-2.64-2.05-4.78-4.65-4.96zM17 13l-5 5-5-5h3V9h4v4h3z"/>
                    </svg>
                </a>
            </div>
        `;
    }

    const isImagePlaceholder = (mediaType === 'image' && msg.message_text === '[Image]');
    const isDocPlaceholder = (mediaType === 'document' && msg.message_text.indexOf('[Document:') === 0);
    if (!isImagePlaceholder && !isDocPlaceholder && msg.message_text) {
        htmlContent += `<p style="margin: 0; white-space: pre-wrap;">${escapeHTML(msg.message_text)}</p>`;
    }

    const timeStr = formatChatTimeStr(msg.created_at);
    htmlContent += `
        <div class="bubble-meta">
            <span>${timeStr}</span>
            ${!isIncoming ? '<span class="bubble-checkmarks">✓✓</span>' : ''}
        </div>
    `;

    bubbleDiv.innerHTML = htmlContent;
    chatContainer.appendChild(bubbleDiv);
}

function updateJourneyProgressUI(status) {
    const container = document.getElementById('journeyProgressContainer');
    if (!container) return;

    if (status.toLowerCase() === 'cancelled') {
        container.innerHTML = `
            <div class="journey-cancelled-banner">
                <span class="cancelled-banner-icon">✕</span>
                <span class="cancelled-banner-text">This enquiry has been cancelled</span>
            </div>
        `;
    } else {
        let stepIndex = 0;
        if (status.toLowerCase() === 'seen') {
            stepIndex = 1;
        } else if (['replied', 'follow-up'].includes(status.toLowerCase())) {
            stepIndex = 2;
        } else if (['booked', 'converted'].includes(status.toLowerCase())) {
            stepIndex = 3;
        }

        container.innerHTML = `
            <div class="journey-progress-strip">
                <div class="journey-line"></div>
                <div class="journey-line-filled" style="width: calc((100% - 120px) * ${stepIndex / 3});"></div>
                <div class="journey-steps">
                    <div class="journey-step ${stepIndex >= 0 ? 'completed' : ''} ${stepIndex === 0 ? 'current' : ''}">
                        <div class="step-dot">
                            ${stepIndex === 0 ? '<span class="step-icon">✈</span>' : ''}
                        </div>
                        <span class="step-label">New</span>
                    </div>
                    <div class="journey-step ${stepIndex >= 1 ? 'completed' : ''} ${stepIndex === 1 ? 'current' : ''}">
                        <div class="step-dot">
                            ${stepIndex === 1 ? '<span class="step-icon">✈</span>' : ''}
                        </div>
                        <span class="step-label">Seen</span>
                    </div>
                    <div class="journey-step ${stepIndex >= 2 ? 'completed' : ''} ${stepIndex === 2 ? 'current' : ''}">
                        <div class="step-dot">
                            ${stepIndex === 2 ? '<span class="step-icon">✈</span>' : ''}
                        </div>
                        <span class="step-label">Replied</span>
                    </div>
                    <div class="journey-step ${stepIndex >= 3 ? 'completed' : ''} ${stepIndex === 3 ? 'current' : ''}">
                        <div class="step-dot">
                            ${stepIndex === 3 ? '<span class="step-icon">✈</span>' : ''}
                        </div>
                        <span class="step-label">Booked</span>
                    </div>
                </div>
            </div>
        `;
    }
}

function pollMessages() {
    const enquiryId = <?php echo $enquiry['id']; ?>;
    const sinceId = getLastMessageId();

    fetch(`poll_messages.php?enquiry_id=${enquiryId}&since_id=${sinceId}`)
    .then(res => res.json())
    .then(data => {
        if (data.success && data.messages && data.messages.length > 0) {
            const chatContainer = document.getElementById('chatContainer');
            const nearBottom = chatContainer ? isScrolledNearBottom(chatContainer) : false;
            
            let hasIncoming = false;

            data.messages.forEach(msg => {
                appendMessageBubble(msg);
                if (msg.direction === 'incoming') {
                    hasIncoming = true;
                }
            });

            if (chatContainer && (nearBottom || !hasIncoming)) {
                scrollToBottomSmooth(chatContainer);
            }

            if (hasIncoming) {
                const badge = document.getElementById('chat_status_badge');
                if (badge && badge.textContent.trim() === 'New') {
                    badge.textContent = 'Seen';
                    badge.className = 'badge seen';
                    updateJourneyProgressUI('Seen');
                }
            }
        }
    })
    .catch(err => console.error('Polling error:', err));
}

let pollIntervalId = null;
const POLL_INTERVAL = 5000;

function startPolling() {
    if (pollIntervalId) return;
    pollIntervalId = setInterval(pollMessages, POLL_INTERVAL);
}

function stopPolling() {
    if (pollIntervalId) {
        clearInterval(pollIntervalId);
        pollIntervalId = null;
    }
}

document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
        stopPolling();
    } else {
        pollMessages();
        startPolling();
    }
});

function openLightbox(src) {
    const lightbox = document.getElementById('lightbox');
    const lightboxImg = document.getElementById('lightbox-img');
    if (lightbox && lightboxImg) {
        lightboxImg.src = src;
        lightbox.classList.add('active');
    }
}

function closeLightbox() {
    const lightbox = document.getElementById('lightbox');
    if (lightbox) {
        lightbox.classList.remove('active');
    }
}
</script>

<!-- Lightbox Modal -->
<div id="lightbox" class="lightbox-overlay" onclick="closeLightbox()">
    <span class="lightbox-close">&times;</span>
    <img id="lightbox-img" class="lightbox-content" onclick="event.stopPropagation()">
</div>

<!-- Success Toast -->
<div id="successToast" class="success-toast">
    <span class="toast-icon">✓</span>
    <span id="toastMessage">Success</span>
</div>

</body>
</html>
