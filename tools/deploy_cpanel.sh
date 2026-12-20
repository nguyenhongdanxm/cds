#!/bin/bash
# Triển khai CDS trên cPanel với nhật ký rõ ràng và không cho tiến trình treo vô hạn.
set -euo pipefail

SOURCE_ROOT="${1:-$PWD}"
DEPLOY_ROOT="${2:-/home/capnachi/cds.noitruxinman.edu.vn/}"

if [ ! -d "$SOURCE_ROOT" ] || [ "$DEPLOY_ROOT" != "/home/capnachi/cds.noitruxinman.edu.vn/" ]; then
  echo "CDS_DEPLOY_ERROR: đường dẫn triển khai không hợp lệ." >&2
  exit 2
fi

echo "CDS_DEPLOY_1/6: bỏ qua kiểm tra nguồn Chuyên môn trên cPanel"

echo "CDS_DEPLOY_2/6: sao chép tài nguyên và thư viện dùng chung"
/usr/bin/timeout 30 /bin/cp -R "$SOURCE_ROOT/assets" "$DEPLOY_ROOT"
/usr/bin/timeout 30 /bin/cp -R "$SOURCE_ROOT/includes" "$DEPLOY_ROOT"

PHP_BIN=""
for candidate in /opt/cpanel/ea-php*/root/usr/bin/php; do
  if [ -x "$candidate" ]; then PHP_BIN="$candidate"; fi
done
if [ -z "$PHP_BIN" ]; then
  for candidate in /usr/bin/php /usr/local/bin/php; do
    if [ -x "$candidate" ]; then PHP_BIN="$candidate"; break; fi
  done
fi
if [ -z "$PHP_BIN" ]; then echo "CDS_DEPLOY_ERROR: không tìm thấy PHP CLI." >&2; exit 3; fi
echo "CDS_DEPLOY_PHP: $($PHP_BIN -v | head -n 1)"

echo "CDS_DEPLOY_3/6: dọn cấu hình nhóm Quản trị viên thử nghiệm"
if ! /usr/bin/timeout 30 "$PHP_BIN" "$SOURCE_ROOT/tools/remove_manager_permission_group.php" "$DEPLOY_ROOT"; then
  echo "CDS_DEPLOY_WARNING: chưa dọn được nhóm Quản trị viên, nhưng tiếp tục deploy." >&2
fi

echo "CDS_DEPLOY_4/6: sao chép phân hệ Chuyên môn"
/usr/bin/timeout 30 /bin/cp -R "$SOURCE_ROOT/chuyenmon" "$DEPLOY_ROOT"
/bin/sed -i 's|chuyenmon-unified.css?v=20260817-1|chuyenmon-unified.css?v=20260820-3|g' "$DEPLOY_ROOT/chuyenmon/includes/header.php"

echo "CDS_DEPLOY_5/6: tích hợp ảnh học sinh"
/usr/bin/timeout 30 /bin/bash "$SOURCE_ROOT/tools/install_student_photo.sh" "$DEPLOY_ROOT"

echo "CDS_DEPLOY_6/6: sao chép các trang chính"
cd "$SOURCE_ROOT"
/usr/bin/timeout 45 /bin/cp activity.php admin.php hoclieu_thanhtich.php hoclieu.php hoclieu_game_goiten.php hoclieu_file.php hoclieu_game.php hoclieu_game_qr_trial.php hoclieu_game_quiz.php hoclieu_game_quiz_join.php hoclieu_game_quiz_screen.php hoclieu_quiz_cards.php hoclieu_game_olympia.php hoclieu_game_olympia_sets.php hoclieu_game_olympia_play.php hoclieu_game_olympia_screen.php hoclieu_game_olympia_live.php hoclieu_game_olympia_rankings.php olympia_stage.php olympia_stage_api.php olympia_san_khau_preview.html chuyenmon.php csdl.php csdl_preweeks.php csdl_export.php csdl_student_cards.php danhgia.php dashboard_settings.php database_admin.php index.php login_notice.php login.php logout.php manifest.webmanifest noitru.php noitru_health_excel.php noitru_attendance.php noitru_list.php noitru_assign.php noitru_assign_enhanced.php noitru_assign_sync.php noitru_room_template.php noitru_room_roles.php noitru_room_roles_data.php noitru_room_quick_save.php push_api.php student_card_students.php student_photo.php student_verify.php sw.js thoikhoabieu.php tkb_xep.php tkb_editor.php tkb_constraints.php tkb_publish.php tkb_exam.php thuvien.php thuvien_book_supplement.php thuvien_bienban.php thietbi_phieu.php thidua.php thidua_baiviet.php thidua_phongnoitru.php tienich_chunhiem.php users.php vanban.php voice-commands-help.php "$DEPLOY_ROOT"

echo "CDS_DEPLOY_OK"
